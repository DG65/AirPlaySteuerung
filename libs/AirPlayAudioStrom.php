<?php

declare(strict_types=1);

require_once __DIR__ . '/AirPlayEreigniskanal.php';
require_once __DIR__ . '/AirPlayAbsender.php';
require_once __DIR__ . '/AirPlayTakt.php';

// ===========================================================================
// Echtzeit-Audiostrom über AirPlay 2 (nach erfolgter Kopplung):
//
//  1. SETUP (Sitzung): eigener Zeit-Port (NTP) → Gerät nennt eventPort;
//     Event-Kanal öffnen (Events-Salt) und dort jede Anfrage mit 200 beantworten.
//  2. SETUP (Strom): type 0x60 = Echtzeit, ct 1 = rohes PCM (kein ALAC),
//     44,1 kHz, 16 Bit, Stereo, 352 Frames je Paket → dataPort, controlPort.
//  3. RECORD, FLUSH, Lautstärke (SET_PARAMETER volume in dB, −30…0, −144 = stumm).
//  4. Pakete im Echtzeittakt: RTP-Kopf (12 Byte) + ChaCha20(PCM Big Endian,
//     AAD = Kopf[4:12]) + 8 Byte Nonce. Nebenbei Sync-Pakete (1 s),
//     /feedback (2 s) und Zeitabfragen des Geräts sofort beantworten.
//  5. Nach dem Ende Stille für die Latenz nachschieben, dann TEARDOWN.
//
// Getestet (20.11.2026) an HomePod (1. Gen.) und HomePod mini, tvOS 27.2.
//
// Stereopaar (ab 0.13.0): Ein Strom an den Haupt-HomePod spielt nur dieser
// (live 29.11.2026). gemeinsamAbspielen() sendet deshalb an jeden Lautsprecher
// einen eigenen Strom, alle mit demselben Zeitanker — wie libraop PR #55, das
// so zwei HomePods auf etwa 25 ms genau zusammen spielen lässt.
// ===========================================================================

final class AirPlayAudioStrom
{
    public const ABTASTRATE = 44100;
    public const FRAMES_JE_PAKET = 352;
    private const BYTES_JE_FRAME = 4;
    private const LATENZ = 22050 + 44100;
    private const NTP_EPOCHE = 0x83AA7E80;
    private const SYNC_ABSTAND = 1.0;
    private const FEEDBACK_ABSTAND = 2.0;

    /** @var resource|null */
    private $zeit = null;
    /** @var resource|null */
    private $steuerung = null;
    /** @var resource|null */
    private $audio = null;
    private ?AirPlayEreigniskanal $ereignisse = null;
    private ?AirPlayChaCha $chiffre = null;
    private int $steuerPort = 0;
    private int $rtpSeq = 0;
    private int $gesendeteFrames = 0;
    private int $startMikro = 0;
    private bool $ersteSync = true;
    private int $zeitAbfragen = 0;     // Diagnose (ab 0.15.2): Zeitabfragen des Geräts
    private int $steuerPakete = 0;
    /** @var callable fn(string): void */
    private $log;

    /** @param string $k gemeinsamer Schlüssel aus der Kopplung */
    public function __construct(private AirPlayRtsp $rtsp, public readonly string $host, private string $k, callable $log)
    {
        $this->log = $log;
        $this->rtsp->setzeWarten(fn (float $s) => $this->bedienen($s));
    }

    /** Lautstärke 0–100 % in AirPlay-dB (−30…0, 0 % = stumm). */
    public static function lautstaerkeDb(float $prozent): float
    {
        return $prozent <= 0 ? -144.0 : -30.0 + 30.0 * min(100.0, $prozent) / 100.0;
    }

    // ------------------------------------------------------------------ Aufbau

    public function einrichten(): void
    {
        $start = microtime(true);
        $this->zeit = self::udpOeffnen($this->rtsp->verbindung->lokaleIp);
        $this->steuerung = self::udpOeffnen($this->rtsp->verbindung->lokaleIp);

        ($this->log)(sprintf('SETUP 1 (Sitzung) an %s, Antworten an %s, Zeit-Port %d', $this->host, $this->rtsp->verbindung->lokaleIp, self::port($this->zeit)));
        $sitzung = AirPlayRtsp::plist($this->setup(1, $start, self::sitzungsBeschreibung(self::port($this->zeit))));
        $ereignisPort = (int)($sitzung['eventPort'] ?? 0);
        if ($ereignisPort > 0) {
            $this->ereignisse = AirPlayEreigniskanal::oeffnen($this->host, $ereignisPort, $this->k, $this->log);
        }

        // Der Schlüssel des Audiostroms ist frei wählbar; wie bei pyatv aus K abgeleitet
        $shk = AirPlayHkdf::sha512('Events-Salt', 'Events-Write-Encryption-Key', $this->k);
        $strom = AirPlayRtsp::plist($this->setup(2, $start, [
            'streams' => [[
                'audioFormat' => 0x800,
                'audioMode' => 'default',
                'controlPort' => self::port($this->steuerung),
                'ct' => 1,
                'isMedia' => true,
                'latencyMax' => 88200,
                'latencyMin' => 11025,
                'shk' => new AirPlayBplistData($shk),
                'spf' => self::FRAMES_JE_PAKET,
                'sr' => self::ABTASTRATE,
                'type' => 0x60,
                'supportsDynamicStreamID' => false,
                'streamConnectionID' => $this->rtsp->sitzungsId,
            ]],
        ]))['streams'][0] ?? [];
        $datenPort = (int)($strom['dataPort'] ?? 0);
        $this->steuerPort = (int)($strom['controlPort'] ?? 0);
        if ($datenPort === 0 || $this->steuerPort === 0) {
            throw new AirPlayFehler('the device did not assign audio ports');
        }
        $audio = @stream_socket_client('udp://' . $this->host . ':' . $datenPort, $nr, $text);
        if ($audio === false) {
            throw new AirPlayFehler('could not open the audio channel (%s)', $text);
        }
        $this->audio = $audio;
        $this->chiffre = new AirPlayChaCha($shk, $shk);
        ($this->log)(sprintf('Strom eingerichtet bei %s in %.1f s: Daten %d, Steuerung %d, Event %d', $this->host, microtime(true) - $start, $datenPort, $this->steuerPort, $ereignisPort));
    }

    /**
     * SETUP mit Diagnose (ab 0.15.2, Forum #30: ein HomePod antwortet nie, unklar auf welchen Schritt und ob er
     * vorher Zeitabfragen schickt). Protokolliert Schritt, Dauer und die bis dahin empfangenen Pakete.
     */
    private function setup(int $schritt, float $start, array $koerper): array
    {
        try {
            $antwort = $this->rtsp->austausch('SETUP', null, [], $koerper);
        } catch (Throwable $e) {
            ($this->log)(sprintf('SETUP %d (%s) bei %s ohne Antwort nach %.1f s, %d Zeitabfragen und %d Steuerpakete vom Gerät empfangen',
                $schritt, $schritt === 1 ? 'Sitzung' : 'Tonstrom', $this->host, microtime(true) - $start, $this->zeitAbfragen, $this->steuerPakete));
            throw $e;
        }
        ($this->log)(sprintf('SETUP %d bei %s beantwortet nach %.1f s, %d Zeitabfragen bis dahin', $schritt, $this->host, microtime(true) - $start, $this->zeitAbfragen));
        return $antwort;
    }

    /** Angaben zum Absender im ersten SETUP (wie ein iPhone, so wie pyatv). */
    private static function sitzungsBeschreibung(int $zeitPort): array
    {
        return AirPlayAbsender::setup(AirPlayAbsender::VERSION_AUDIO, [
            'timingPort' => $zeitPort,
            'timingProtocol' => 'NTP',
            'isMultiSelectAirPlay' => true,
            'groupContainsGroupLeader' => false,
            'senderSupportsRelay' => false,
            'statsCollectionEnabled' => false,
        ]);
    }

    // ------------------------------------------------------------------ Wiedergabe

    /**
     * PCM abspielen (44,1 kHz, 16 Bit, Stereo, Big Endian). Blockiert bis zum Ende.
     * @param float|null $lautstaerke 0–100 %, null = Lautstärke des Geräts nicht ändern
     * @return array{pakete:int, dauer:float, verspaetet:int, ausgefallen:list<string>}
     */
    public function abspielen(string $pcm, ?float $lautstaerke): array
    {
        return self::gemeinsamAbspielen([$this], $pcm, $lautstaerke, $this->log);
    }

    /**
     * Dasselbe PCM an mehrere Empfänger in einem Durchlauf (Stereopaar, ab 0.13.0): alle Ströme bekommen
     * denselben Zeitanker (Startzeit, RTP-Zeit, Latenz), jedes Paket geht im selben Takt an alle, und die
     * Zeitabfragen aller Geräte beantwortet dieselbe Uhr. So spielt jedes Gerät Frame n zur selben NTP-Zeit.
     * Fällt ein weiterer Empfänger (Index > 0) aus, läuft der Strom zu den übrigen weiter; der erste ist Pflicht.
     * @param list<AirPlayAudioStrom> $stroeme
     * @return array{pakete:int, dauer:float, verspaetet:int, ausgefallen:list<string>}
     */
    public static function gemeinsamAbspielen(array $stroeme, string $pcm, ?float $lautstaerke, callable $log): array
    {
        if ($stroeme === []) {
            throw new LogicException('no stream');
        }
        foreach ($stroeme as $s) {
            if ($s->chiffre === null) {
                throw new LogicException('stream not set up');
            }
        }
        $ausgefallen = [];
        $aktiv = $stroeme;
        $start = self::jetztMikro();
        foreach ($aktiv as $i => $s) {
            self::schonend($aktiv, $i, $ausgefallen, $log, fn () => $s->starten($lautstaerke, $start));
        }

        $paketBytes = self::FRAMES_JE_PAKET * self::BYTES_JE_FRAME;
        $pakete = $pcm === '' ? [] : str_split($pcm, $paketBytes);
        $gesamt = count($pakete) + (int)ceil(self::LATENZ / self::FRAMES_JE_PAKET);
        $stille = str_repeat("\0", $paketBytes);
        $takt = new AirPlayTakt(self::FRAMES_JE_PAKET / self::ABTASTRATE);
        $t0 = hrtime(true);
        $naechsteSync = self::SYNC_ABSTAND;
        $naechstesFeedback = self::FEEDBACK_ABSTAND;
        $verspaetet = 0;
        for ($i = 0; $i < $gesamt; $i++) {
            self::wartenBis($aktiv, $takt->soll($i) - AirPlayTakt::VORLAUF, $t0, $ausgefallen, $log);
            $frames = str_pad($pakete[$i] ?? $stille, $paketBytes, "\0");
            foreach ($aktiv as $s) {
                $s->paketSenden($frames, $i === 0);
            }

            $vergangen = (hrtime(true) - $t0) / 1e9;
            if ($takt->verspaetet($i, $vergangen)) {
                $verspaetet++;
            }
            $sync = $vergangen >= $naechsteSync;
            $feedback = $vergangen >= $naechstesFeedback;
            foreach ($aktiv as $n => $s) {
                self::schonend($aktiv, $n, $ausgefallen, $log, function () use ($s, $sync, $feedback): void {
                    if ($sync) {
                        $s->sync();
                    }
                    if ($feedback) {
                        $s->rtsp->sendenOhneAntwort('POST', '/feedback');
                    }
                });
            }
            if ($sync) {
                $naechsteSync += self::SYNC_ABSTAND;
            }
            if ($feedback) {
                $naechstesFeedback += self::FEEDBACK_ABSTAND;
            }
            foreach ($aktiv as $n => $s) {
                self::schonend($aktiv, $n, $ausgefallen, $log, fn () => $s->rtsp->antwortenVerwerfen());
            }
        }
        // Wie bisher erst nach der Spielzeit des letzten Pakets zurückkehren (TEARDOWN danach).
        self::wartenBis($aktiv, $takt->soll($gesamt), $t0, $ausgefallen, $log);
        $dauer = (hrtime(true) - $t0) / 1e9;
        $log(sprintf('%d Pakete in %.2f s an %d Empfänger gesendet, %d verspätet', $gesamt, $dauer, count($aktiv), $verspaetet));
        return ['pakete' => $gesamt, 'dauer' => $dauer, 'verspaetet' => $verspaetet, 'ausgefallen' => $ausgefallen];
    }

    /**
     * Arbeit an einem Strom; scheitert sie bei einem weiteren Empfänger, fällt nur dieser aus der Liste.
     * @param array<int, AirPlayAudioStrom> $aktiv
     */
    private static function schonend(array &$aktiv, int $index, array &$ausgefallen, callable $log, callable $arbeit): void
    {
        try {
            $arbeit();
        } catch (Throwable $e) {
            if ($index === 0 || !isset($aktiv[$index])) {
                throw $e;
            }
            $log(sprintf('Empfänger %s ausgefallen: %s', $aktiv[$index]->host, $e->getMessage()));
            $ausgefallen[] = $aktiv[$index]->host;
            $aktiv[$index]->schliessen();
            unset($aktiv[$index]);
        }
    }

    /** Wartet höchstens $sekunden und bedient dabei die Kanäle aller Ströme (ein gemeinsames select). */
    /**
     * Bis $ziel Sekunden nach $t0 warten und dabei Zeitabfragen/Antworten bedienen. Kommt nichts, schläft der Rest.
     * @param array<int, AirPlayAudioStrom> $aktiv
     */
    private static function wartenBis(array &$aktiv, float $ziel, int $t0, array &$ausgefallen, callable $log): void
    {
        $warten = $ziel - (hrtime(true) - $t0) / 1e9;
        if ($warten <= 0) {
            return;
        }
        self::alleBedienen($aktiv, $warten, $ausgefallen, $log);
        $rest = $ziel - (hrtime(true) - $t0) / 1e9;
        if ($rest > 0) {
            usleep((int)($rest * 1e6));
        }
    }

    private static function alleBedienen(array &$aktiv, float $sekunden, array &$ausgefallen, callable $log): void
    {
        $lesen = [];
        $zuordnung = [];
        foreach ($aktiv as $n => $s) {
            foreach ($s->sockets() as $sock) {
                $lesen[] = $sock;
                $zuordnung[] = [$n, $sock];
            }
        }
        $schreiben = null;
        $fehler = null;
        $mikro = max(0, (int)($sekunden * 1e6));
        if ($lesen === [] || @stream_select($lesen, $schreiben, $fehler, intdiv($mikro, 1000000), $mikro % 1000000) < 1) {
            return;
        }
        foreach ($zuordnung as [$n, $sock]) {
            if (in_array($sock, $lesen, true) && isset($aktiv[$n])) {
                $s = $aktiv[$n];
                self::schonend($aktiv, $n, $ausgefallen, $log, fn () => $s->socketBedienen($sock));
            }
        }
    }

    /** @param int|null $startMikro gemeinsamer Zeitanker mehrerer Ströme (Unix-Zeit in µs), null = jetzt */
    private function starten(?float $lautstaerke, ?int $startMikro = null): void
    {
        $this->rtpSeq = random_int(0, 0xFFFF);
        $this->startMikro = $startMikro ?? self::jetztMikro();
        $this->gesendeteFrames = 0;
        $this->ersteSync = true;
        $this->sync();
        $this->rtsp->sendenOhneAntwort('POST', '/feedback');
        $this->rtsp->austausch('RECORD');
        $this->rtsp->austausch('FLUSH', null, ['Range' => 'npt=0-', 'Session' => 0, 'RTP-Info' => 'seq=' . $this->rtpSeq . ';rtptime=' . $this->rtpZeit()]);
        if ($lautstaerke !== null) {
            $this->rtsp->austausch('SET_PARAMETER', null, [], sprintf('volume: %.6f', self::lautstaerkeDb($lautstaerke)), 'text/parameters');
        }
    }

    private function paketSenden(string $frames, bool $erstes): void
    {
        $kopf = pack('CCnNN', 0x80, $erstes ? 0xE0 : 0x60, $this->rtpSeq, $this->rtpZeit(), $this->rtsp->sitzungsId);
        $nonce = $this->chiffre->naechsteNonce();
        @fwrite($this->audio, $kopf . $this->chiffre->encrypt($frames, substr($kopf, 4, 8)) . substr($nonce, -8));
        $this->rtpSeq = ($this->rtpSeq + 1) & 0xFFFF;
        $this->gesendeteFrames += self::FRAMES_JE_PAKET;
    }

    private function rtpZeit(): int
    {
        return ($this->gesendeteFrames + self::LATENZ) & 0xFFFFFFFF;
    }

    private function sync(): void
    {
        [$sek, $bruch] = self::ntp($this->startMikro + intdiv($this->gesendeteFrames * 1000000, self::ABTASTRATE));
        $paket = pack('CCnNNNN', $this->ersteSync ? 0x90 : 0x80, 0xD4, 7, ($this->rtpZeit() - self::LATENZ) & 0xFFFFFFFF, $sek, $bruch, $this->rtpZeit());
        $this->ersteSync = false;
        stream_socket_sendto($this->steuerung, $paket, 0, $this->host . ':' . $this->steuerPort);
    }

    // ------------------------------------------------------------------ Nebenkanäle

    /** Wartet höchstens $sekunden auf Daten und bedient Steuerverbindung, Zeit-, Steuer- und Event-Kanal. */
    public function bedienen(float $sekunden): void
    {
        $lesen = $this->sockets();
        $schreiben = null;
        $fehler = null;
        $mikro = max(0, (int)($sekunden * 1e6));
        if (@stream_select($lesen, $schreiben, $fehler, intdiv($mikro, 1000000), $mikro % 1000000) < 1) {
            return;
        }
        foreach ($lesen as $s) {
            $this->socketBedienen($s);
        }
    }

    /** @return list<resource> Kanäle, auf denen das Gerät etwas schicken kann */
    private function sockets(): array
    {
        return array_values(array_filter([$this->rtsp->verbindung->socket, $this->zeit, $this->steuerung, $this->ereignisse?->verbindung->socket]));
    }

    /** @param resource $s */
    private function socketBedienen($s): void
    {
        match (true) {
            $s === $this->rtsp->verbindung->socket => $this->steuerverbindungLesen(),
            $s === $this->zeit => $this->zeitAbfrageBeantworten(),
            $s === $this->steuerung => $this->steuerPaketLesen(),
            default => $this->ereignisseBedienen(),
        };
    }

    private function steuerverbindungLesen(): void
    {
        if (!$this->rtsp->verbindung->einlesen()) {
            throw new AirPlayFehler('the device closed the connection');
        }
    }

    private function steuerPaketLesen(): void
    {
        $paket = (string)stream_socket_recvfrom($this->steuerung, 2048);
        $this->steuerPakete++;
        if (strlen($paket) > 1 && (ord($paket[1]) & 0x7F) === 0x55) {
            ($this->log)('Gerät fordert verlorene Pakete nach (nicht unterstützt)');
        }
    }

    private function zeitAbfrageBeantworten(): void
    {
        $paket = (string)stream_socket_recvfrom($this->zeit, 128, 0, $von);
        if (strlen($paket) < 32) {
            return;
        }
        $this->zeitAbfragen++;
        $a = unpack('Cproto/Ctyp/nseq/Nfrei/Nref_s/Nref_f/Nemp_s/Nemp_f/Nsend_s/Nsend_f', $paket);
        [$sek, $bruch] = self::ntp(self::jetztMikro());
        stream_socket_sendto($this->zeit, pack('CCnNNNNNNN', $a['proto'], 0xD3, 7, 0, $a['send_s'], $a['send_f'], $sek, $bruch, $sek, $bruch), 0, $von);
    }

    private function ereignisseBedienen(): void
    {
        if ($this->ereignisse !== null && !$this->ereignisse->bedienen()) {
            $this->ereignisse->schliessen();
            $this->ereignisse = null;
        }
    }

    // ------------------------------------------------------------------ Abbau

    /** Strom beenden und alle Kanäle schließen. Wirft nie. */
    public function schliessen(): void
    {
        try {
            if ($this->audio !== null) {
                $this->bedienen(0.05);
                $this->rtsp->antwortenVerwerfen();
                $this->rtsp->austausch('TEARDOWN', null, ['Session' => 0]);
            }
        } catch (Throwable $e) {
            ($this->log)('TEARDOWN: ' . $e->getMessage());
        }
        foreach ([$this->audio, $this->zeit, $this->steuerung] as $s) {
            if (is_resource($s)) {
                @fclose($s);
            }
        }
        $this->audio = $this->zeit = $this->steuerung = null;
        $this->ereignisse?->schliessen();
        $this->ereignisse = null;
        $this->rtsp->setzeWarten(null);
    }

    // ------------------------------------------------------------------ Hilfen

    /** @return resource */
    private static function udpOeffnen(string $lokaleIp)
    {
        $s = @stream_socket_server('udp://' . $lokaleIp . ':0', $nr, $text, STREAM_SERVER_BIND);
        if ($s === false) {
            throw new AirPlayFehler('could not open a UDP port (%s)', $text);
        }
        stream_set_blocking($s, false);
        return $s;
    }

    private static function port($socket): int
    {
        $name = (string)stream_socket_get_name($socket, false);
        return (int)substr($name, (int)strrpos($name, ':') + 1);
    }

    /** NTP-Zeit (Sekunden seit 1900, Bruchteil) zu einer Unix-Zeit in Mikrosekunden. */
    private static function ntp(int $mikro): array
    {
        $sek = intdiv($mikro, 1000000);
        return [($sek + self::NTP_EPOCHE) & 0xFFFFFFFF, intdiv(($mikro - $sek * 1000000) << 32, 1000000) & 0xFFFFFFFF];
    }

    private static function jetztMikro(): int
    {
        return (int)(microtime(true) * 1e6);
    }
}
