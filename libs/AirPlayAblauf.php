<?php

declare(strict_types=1);

require_once __DIR__ . '/AirPlaySitzung.php';
require_once __DIR__ . '/AirPlayAppleMusic.php';

// ===========================================================================
// Abläufe, wie das Modul sie braucht — je Aufruf eine eigene, kurze Sitzung
// (Verbindung, Kopplung, Kanal, schließen). Rein in PHP ohne Symcon.
//
// Für die Anzeige bleibt keine Verbindung offen: das Modul fragt per Timer ab
// (Dietmars Entscheidung 20.11.2026). Eine Abfrage dauert etwa 1,5–3 s.
// ===========================================================================

final class AirPlayAblauf
{
    /** Wartezeit, bis das Gerät nach dem Verbinden Zustand und Titel geschickt hat. */
    private const LESEZEIT = 1.5;
    private const COVERZEIT = 3.0;
    /** Wartezeit nach einer Paar-Durchsage, bevor das Paar weiterspielt (live ermittelt 29.11.2026). */
    private const PAAR_PAUSE = 3.0;

    /** @param callable $log fn(string): void */
    /**
     * $steuerHost: Gerät für Zustand, Befehle und Lautstärke (ab 0.15.0). Im Stereopaar kennt nur der gerade führende
     * HomePod die laufende Wiedergabe; ein Mitglied meldet einen alten Stand ohne Lautstärke (live 15.12.2026).
     * Leer = dieses Gerät.
     */
    public function __construct(private string $host, private $log, private int $port = AirPlaySitzung::PORT, private string $steuerHost = '')
    {
        if ($this->steuerHost === '') {
            $this->steuerHost = $this->host;
        }
    }

    /**
     * Wiedergabezustand lesen; Cover nur anfordern, wenn $coverSchluessel nicht zum aktuellen Titel passt.
     * $andere (ab 0.15.1): übrige Lautsprecher eines Paars. Meldet das Steuergerät keine Lautstärke (Mitglied mit altem
     * Stand), wird reihum dort gelesen; der erste mit Lautstärke führt.
     * @param list<string> $andere
     * @return array AirPlayMrp::wiedergabe() + ['coverSchluessel' => string, 'steuerHost' => string]
     */
    public function zustand(string $coverSchluessel = '', array $andere = []): array
    {
        $w = $this->zustandBei($this->steuerHost, $coverSchluessel) + ['steuerHost' => $this->steuerHost];
        if ($w['lautstaerke'] === null) {
            foreach (array_diff(array_merge([$this->host], $andere), [$this->steuerHost, '']) as $h) {
                try {
                    $x = $this->zustandBei($h, $coverSchluessel);
                } catch (Throwable) {
                    continue;
                }
                if ($x['lautstaerke'] !== null) {
                    return $x + ['steuerHost' => $h];
                }
            }
        }
        return $w;
    }

    private function zustandBei(string $host, string $coverSchluessel): array
    {
        return $this->mitFernsteuerung(function (AirPlayFernsteuerung $f) use ($coverSchluessel): array {
            $f->warten(self::LESEZEIT);
            $w = $f->mrp->wiedergabe();
            $schluessel = self::coverSchluessel($w);
            if ($schluessel !== '' && $schluessel !== $coverSchluessel && $w['cover'] === '') {
                $f->coverAnfordern();
                $ende = microtime(true) + self::COVERZEIT;
                do {
                    $f->warten(0.25);
                    $w = $f->mrp->wiedergabe();
                } while ($w['cover'] === '' && microtime(true) < $ende);
            }
            return $w + ['coverSchluessel' => $schluessel];
        }, $host);
    }

    /**
     * Diagnose (ab 0.15.2, Forum #30): Statuskennung der Geräte aus GET /info protokollieren, damit sich ein nicht
     * erreichter Lautsprecher mit dem erreichten vergleichen lässt. Eigene kurze Verbindung, ohne Kopplung.
     * @param list<string> $hosts
     */
    private function statusProtokollieren(array $hosts): void
    {
        foreach (array_values(array_unique($hosts)) as $h) {
            try {
                $s = new AirPlaySitzung($h, $this->log, $h === $this->host ? $this->port : AirPlaySitzung::PORT, 2.0);
                try {
                    $i = $s->info();
                } finally {
                    $s->schliessen();
                }
                $txt = AirPlayGeraete::txtAusInfo($i);
                ($this->log)(sprintf('Status %s: statusFlags 0x%X, flags %s, Software %s, Gruppe %s, führt %s', $h, (int)($i['statusFlags'] ?? 0),
                    $txt['flags'] ?? '?', (string)($i['sourceVersion'] ?? $txt['srcvers'] ?? '?'), $txt['gid'] ?? $txt['pgid'] ?? '-', $txt['igl'] ?? '?'));
            } catch (Throwable $e) {
                ($this->log)('Status ' . $h . ' nicht lesbar: ' . $e->getMessage());
            }
        }
    }

    /** Schlüssel, an dem ein Titelwechsel erkannt wird. */
    public static function coverSchluessel(array $w): string
    {
        return $w['titel'] === '' ? '' : md5($w['titel'] . '|' . $w['interpret'] . '|' . $w['album']);
    }

    /** Befehl senden (play, pause, next, previous …) und den neuen Zustand liefern. */
    public function befehl(string $name): array
    {
        return $this->mitFernsteuerung(function (AirPlayFernsteuerung $f) use ($name): array {
            $f->warten(0.5);
            $f->befehl($name);
            $f->warten(1.0);
            return $f->mrp->wiedergabe();
        });
    }

    /**
     * Apple-Music-Titel als Warteschlange starten (Song-IDs aus AirPlayAppleMusic).
     * @param list<string> $ids
     */
    public function titelliste(array $ids, bool $zufall, bool $ersterFest = false): array
    {
        $plist = AirPlayAppleMusic::warteschlange($ids, $zufall, $ersterFest);
        return $this->mitFernsteuerung(function (AirPlayFernsteuerung $f) use ($plist): array {
            $f->warten(0.5);
            $f->warteschlange($plist);
            $f->warten(2.0);
            return $f->mrp->wiedergabe();
        });
    }

    /** Lautstärke 0–100 % setzen; liefert die vom Gerät bestätigte Lautstärke. */
    public function lautstaerke(float $prozent): ?float
    {
        return $this->mitFernsteuerung(function (AirPlayFernsteuerung $f) use ($prozent): ?float {
            $f->warten(0.5);
            $f->lautstaerke($prozent);
            return $f->mrp->lautstaerke;
        });
    }

    /**
     * Durchsage abspielen. Mit $fortsetzen werden vorher Zustand und Lautstärke gemerkt und danach
     * wiederhergestellt (Play nur, wenn vorher etwas spielte; die Durchsage pausiert die Wiedergabe).
     * $weitere: Adressen der übrigen Lautsprecher eines Stereopaars (dieses Gerät ist der Haupt-HomePod).
     * Sie bekommen denselben Strom mit gemeinsamem Zeitanker; vorher wird das Paar pausiert, danach
     * PAAR_PAUSE gewartet, bevor es weiterspielt (sonst fällt das Mitglied aus der Wiedergabe, live 29.11.2026).
     * Ein nicht erreichbarer weiterer Lautsprecher lässt die Durchsage nicht scheitern (in nichtErreicht).
     * @param float|null $lautstaerke 0–100 %, null = Lautstärke des Geräts nicht ändern
     * @param list<string> $weitere
     * Scheitert das Wiederherstellen, gilt die Durchsage trotzdem als gespielt (Grund in wiederherstellenFehler).
     * @return array{verspaetet:int, fortgesetzt:bool, lautstaerkeZurueck:bool, wiederherstellenFehler:string, lautsprecher:int, nichtErreicht:array<string,string>, zustandFehler:string, pauseFehlt:bool, steuerHost:string}
     */
    public function durchsage(string $pcm, ?float $lautstaerke, bool $fortsetzen, array $weitere = [], array $nurSteuerung = []): array
    {
        $weitere = array_values(array_unique(array_filter($weitere, fn (string $h): bool => $h !== '' && $h !== $this->host)));
        // $nurSteuerung (ab 0.15.1): Paar-Lautsprecher, die gerade ausgelassen werden (antworteten zuletzt nicht auf SETUP) —
        // für die Suche nach dem führenden Lautsprecher trotzdem fragen, aber keinen Ton schicken.
        $paar = array_values(array_unique(array_merge($weitere, array_filter($nurSteuerung, fn (string $h): bool => $h !== '' && $h !== $this->host))));
        $vorher = null;
        $zustandFehler = '';
        $steuer = $this->steuerHost;
        if ($fortsetzen || $paar !== []) {
            try {
                $lesen = function (AirPlayFernsteuerung $f) use ($paar): array {
                    $f->warten(self::LESEZEIT);
                    $w = $f->mrp->wiedergabe();
                    if ($paar !== [] && $w['zustand'] === 'playing') {
                        $f->befehl('pause');   // Paar anhalten, bevor das Mitglied eine eigene Sitzung bekommt
                        // Pause nachprüfen (ab 0.15.0): live 15.12.2026 bestätigte der HomePod einmal, spielte aber weiter —
                        // dann nahm er die Durchsage an, ohne sie hörbar abzuspielen.
                        for ($versuch = 1; $versuch <= 2; $versuch++) {
                            $f->warten(1.0);
                            if ($f->mrp->wiedergabe()['zustand'] !== 'playing') {
                                break;
                            }
                            if ($versuch === 2) {
                                $w['pauseFehlt'] = true;
                                ($this->log)('Pause wirkt nicht: das Gerät spielt weiter');
                                break;
                            }
                            ($this->log)('Pause wirkt nicht, zweiter Versuch');
                            $f->befehl('pause');
                        }
                    }
                    return $w;
                };
                try {
                    $vorher = $this->mitFernsteuerung($lesen, $steuer);
                } catch (Throwable $e) {
                    // Ein zweiter Versuch: Der führende HomePod eines Paars antwortete live 15.12.2026 einmal 5 s nicht
                    // auf die Kopplung — ohne gelesenen Zustand entfallen sonst Anhalten, Fortsetzen und Lautstärke.
                    ($this->log)('Zustand vor der Durchsage: zweiter Versuch nach ' . $e->getMessage());
                    usleep(500000);
                    $vorher = $this->mitFernsteuerung($lesen, $steuer);
                }
                // Ohne Lautstärke antwortet ein Paar-Mitglied mit altem Stand: dann den führenden Lautsprecher suchen
                if ($vorher['lautstaerke'] === null) {
                    foreach (array_diff(array_merge([$this->host], $paar), [$steuer]) as $h) {
                        try {
                            $w = $this->mitFernsteuerung($lesen, $h);
                        } catch (Throwable) {
                            continue;
                        }
                        if ($w['lautstaerke'] !== null) {
                            ($this->log)(sprintf('Wiedergabe wird von %s gesteuert (führender Lautsprecher des Paars)', $h));
                            [$steuer, $vorher] = [$h, $w];
                            break;
                        }
                    }
                }
            } catch (Throwable $e) {
                $zustandFehler = AirPlayText::fehler($e);   // ab 0.14.1 auch im Ergebnis (Forum #22), nicht nur im Debug
                ($this->log)('Zustand vor der Durchsage nicht lesbar: ' . $e->getMessage());
            }
            if (!$fortsetzen && $vorher !== null) {
                // Ohne Fortsetzen nur rückgängig machen, was das Paar-Pausieren selbst angerichtet hat
                $vorher = $vorher['zustand'] === 'playing' ? ['lautstaerke' => null] + $vorher : null;
            }
        }

        $nichtErreicht = [];
        $sitzungen = [];
        try {
            $haupt = new AirPlaySitzung($this->host, $this->log, $this->port);
            $sitzungen[] = $haupt;
            $haupt->koppeln();
            // Erst alle koppeln (dauert je Gerät rund eine Sekunde), dann alle Ströme kurz hintereinander einrichten
            foreach ($weitere as $h) {
                try {
                    $s = new AirPlaySitzung($h, $this->log, AirPlaySitzung::PORT);
                } catch (Throwable $e) {
                    $nichtErreicht[$h] = AirPlayText::fehler($e);
                    continue;
                }
                try {
                    $s->koppeln();
                    $sitzungen[] = $s;
                } catch (Throwable $e) {
                    $nichtErreicht[$h] = AirPlayText::fehler($e);
                    $s->schliessen();
                }
            }
            $haupt->audioEinrichten();
            $stroeme = [$haupt->strom()];
            foreach (array_slice($sitzungen, 1) as $s) {
                try {
                    $s->audioEinrichten();
                    $stroeme[] = $s->strom();
                } catch (Throwable $e) {
                    $nichtErreicht[$s->host] = AirPlayText::fehler($e);
                }
            }
            if ($nichtErreicht !== []) {
                $this->statusProtokollieren(array_merge([$this->host], array_keys($nichtErreicht)));
            }
            $ergebnis = AirPlayAudioStrom::gemeinsamAbspielen($stroeme, $pcm, $lautstaerke, $this->log);
            foreach ($ergebnis['ausgefallen'] as $h) {
                $nichtErreicht[$h] = AirPlayText::t('connection lost during the announcement');
            }
            $lautsprecher = count($stroeme) - count($ergebnis['ausgefallen']);
        } finally {
            foreach ($sitzungen as $s) {
                $s->schliessen();
            }
        }
        foreach ($nichtErreicht as $h => $grund) {
            ($this->log)(sprintf('Weiterer Lautsprecher %s nicht erreicht: %s', $h, $grund));
        }

        $fortgesetzt = false;
        $lautZurueck = false;
        $fehler = '';
        $wiederSpielen = $vorher !== null && $vorher['zustand'] === 'playing';
        $alteLautstaerke = $vorher !== null && $lautstaerke !== null ? $vorher['lautstaerke'] : null;
        if ($wiederSpielen || $alteLautstaerke !== null) {
            if ($paar !== []) {
                usleep((int)(self::PAAR_PAUSE * 1e6));
            }
            try {
                $this->mitFernsteuerung(function (AirPlayFernsteuerung $f) use ($wiederSpielen, $alteLautstaerke, &$fortgesetzt, &$lautZurueck): void {
                    $f->warten(0.5);
                    if ($alteLautstaerke !== null) {
                        $f->lautstaerke((float)$alteLautstaerke);
                        $lautZurueck = true;
                    }
                    if ($wiederSpielen) {
                        $f->befehl('play');
                        $fortgesetzt = true;
                    }
                }, $steuer);
            } catch (Throwable $e) {
                $fehler = AirPlayText::fehler($e);
                ($this->log)('Wiederherstellen nach der Durchsage fehlgeschlagen: ' . $e->getMessage());
            }
        }
        return [
            'verspaetet' => $ergebnis['verspaetet'], 'fortgesetzt' => $fortgesetzt, 'lautstaerkeZurueck' => $lautZurueck,
            'wiederherstellenFehler' => $fehler, 'lautsprecher' => $lautsprecher, 'nichtErreicht' => $nichtErreicht,
            'zustandFehler' => $zustandFehler, 'pauseFehlt' => (bool)($vorher['pauseFehlt'] ?? false), 'steuerHost' => $steuer,
        ];
    }

    /** Nur koppeln und Geräteinfo lesen. */
    public function info(): array
    {
        $sitzung = new AirPlaySitzung($this->host, $this->log, $this->port);
        try {
            $sitzung->koppeln();
            return $sitzung->info();
        } finally {
            $sitzung->schliessen();
        }
    }

    private function mitFernsteuerung(callable $arbeit, ?string $host = null): mixed
    {
        $host ??= $this->steuerHost;
        $sitzung = new AirPlaySitzung($host, $this->log, $host === $this->host ? $this->port : AirPlaySitzung::PORT);
        try {
            $sitzung->koppeln();
            return $arbeit($sitzung->fernsteuerung());
        } finally {
            $sitzung->schliessen();
        }
    }
}
