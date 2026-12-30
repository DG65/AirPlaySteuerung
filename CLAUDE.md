# AirPlay-Steuerung — Hinweise für die Arbeit an diesem Repository

## Einordnung

- **Eigenständiges DG65-Modul**, weder NRG-Stack noch DG65-Toolkit (20.11.2026). `library.json→name`
  = „AirPlay-Steuerung", Repo `DG65/AirPlaySteuerung`. Push, Release und Store-Einreichung nur mit Freigabe des
  Autors. Die handwerklichen Regeln des DG65-Verbunds (SUITE.md: Store-Review-Checkliste, Formular-Konvention,
  Zweisprachigkeit) gelten.
- Module/Präfixe: `AirPlayGeraet` (AIRP, `{2BB8B63A-9A5A-4704-8230-C18259F9F3E7}`), `AirPlayKonfigurator`
  (AIRPC, `{B3546B70-328B-4640-B8D2-90C2F2D52DDB}`), Bibliothek `{F4937700-A1EF-41E6-B9B4-9F375903FB30}`.
  Klassen/Präfixe/GUIDs eingefroren, sobald eine Instanz existiert. Prüfung 20.11.2026: kein Symcon-Modul
  mit AirPlay/Apple/HomePod im Namen, Präfixe frei.
- Abgrenzung: README-Abschnitt „Ziele und Abgrenzung" (ganz oben) — keine Apple-TV-Fernbedienung, auch später nicht;
  KaiS' Store-Modul „Apple TV" (schnittcher.info.ips.appletv, MQTT) ausdrücklich empfohlen. KaiS am 22.11.2026 per PN
  informiert (Antwort offen) — Store-Einreichung erst nach Antwort oder angemessener Wartezeit. LG webOS gehört nicht hierher
  (PeterChrisben baut ein Modul).

## Aufbau (libs/)

- `AirPlayKrypto` (bplist, TLV8, SRP, ChaCha20, HKDF, UUID) → `AirPlayVerbindung` (TCP + HAP-Rahmen) →
  `AirPlayRtsp` (HTTP/RTSP, CSeq, Warte-Haken) → `AirPlayKopplung` (transient, liefert K) →
  `AirPlayEreigniskanal` (Event-Kanal, gemeinsam) → `AirPlayAudioStrom` (Echtzeit-PCM) bzw.
  `AirPlayFernsteuerung` (MRP-Tunnel: `AirPlayDatenkanal` + `AirPlayProtobuf` + `AirPlayMrp`) →
  `AirPlaySitzung` (Fassade) → `AirPlayAblauf` (je Aktion eine kurze Sitzung: Zustand, Befehl, Lautstärke,
  Durchsage mit Fortsetzen). Alles ohne Symcon, prüfbar mit `.tools/test-airplay.php`.
- Fehler der Bibliotheken als `AirPlayFehler` (englische Vorlage + Werte), übersetzt im Modul über
  `AirPlayText::fehler()`. Texte: `.tools/locale-de.php` erzeugt alle locale.json, `.tools/texte-sammeln.php` prüft.
- Anzeige per Timer-Abfrage statt Dauerverbindung (Entscheidung 20.11.2026): je Abfrage ~2 s, Standard 15 s.
- **AirPlay-Gerät (ab 0.9.0):** `AirPlayGeraet/module.php` = Lebenszyklus, `RequestAction`-Verteiler, Infrastruktur
  (`mitSperre`, `exklusiv`, `ablauf`, `ergebnis`/`fehler`). Fachlogik in Traits unter libs/: `AirPlayGeraetDurchsage`
  (alle Wege enden in `durchsageAbspielen`: Lautstärke inkl. Nachtgrenze → Sperre → Sitzung → Ergebnis → Protokoll →
  Kachel), `AirPlayGeraetWiedergabe` (MRP, Apple Music, Favoriten, Variablen), `AirPlayGeraetZeitplan` (Ansagen +
  Wecker über einen Timer, Rampe), `AirPlayGeraetOberflaeche` (Formular-Panels, Kachel `AirPlayGeraet/module.html`).
  Kachel (ab 0.11.0): Raumklima über Properties Temperature-/HumidityVariable (VM_UPDATE → `kachelAktualisieren`),
  „Als Nächstes" aus Attribut ScheduleNext (`zeitplanStellen` aktualisiert die Kachel), Cover-Größe TileCover;
  Randabstände aus Symcons `--margin-*` (ab 9.1, Platz für den Kacheltitel).
  Interne Timer → `IPS_RequestAction(…, 'RunQueue'|'RunSchedule'|'RunRamp')`, keine öffentlichen Run-Funktionen.
  Anwesenheit (ab 0.10.0): `wegenAbwesenheitAuslassen(quelle)` — schedule/alarm über PresenceSchedule, queue über
  PresenceQueue; script/form/tile nie. Geprüft in Warteschlange und Zeitplan, nicht in `sprechen()`.
- Push (AirPlay-Klima ab 0.10.0): `libs/AirPlayPush.php` nach SUITE.md Stolperstein 22 — Kachel-Visualisierung über
  `VISU_PostNotificationEx` (6 Parameter), WebFront über `WFC_PushNotification`, byte-sicher gekürzt. Ziel wählt der
  Nutzer (SelectInstance), keine Auto-Discovery. Gemeldet wird nur der Wechsel (Attribut OutageReported).
- Reine Regeln ohne Symcon: `AirPlayLautstaerke` (Nachtgrenze, Rampe), `AirPlayProtokoll`, `AirPlayWarteschlange`, `AirPlayGruppe`,
  `AirPlayZeitplan` (+ Platzhalter), `AirPlayHttp`, `AirPlayText::sprechtext` (eine Sprechtext-Regel für alle Dienste).
- Prüfstände: `.tools/test-airplay.php` (Bibliotheken, Store-Regeln inkl. Traits, Texte) und `.tools/test-module.php`
  (Module in `.tools/symcon-attrappe.php`, Sprache aus `.tools/wyoming-attrappe.php`). Beide vor jedem Commit.

## Protokoll — belegte Fakten (20.11.2026, HomePod 1. Gen. + mini, tvOS 27.2.1)

- Referenz pyatv 0.18.0 (MIT), nur als Werkzeug im Notizbereich installiert, nicht Teil des Moduls.
- Kopplung „transient": POST /pair-pin-start, /pair-setup M1 (Method 0, Seq 1, Flags 0x10), M3 (A, M1);
  PIN 3939, SRP-6a 3072/SHA-512 wie srptools (Salz als rohe Bytes, sonst minimal kodiert). Danach
  RTSP verschlüsselt mit HKDF-SHA512(K, Control-Salt, Control-Write/Read-Encryption-Key).
- SETUP 1 → eventPort; Event-Kanal mit Events-Salt (aus = Read-Key, ein = Write-Key); Gerät schickt dort
  sofort `POST /command` type updateInfo, wir antworten 200.
- SETUP 2: type 0x60, ct 1 (rohes PCM, kein ALAC nötig), audioFormat 0x800, spf 352, sr 44100,
  shk = HKDF(Events-Salt, Events-Write)[0:32]. Pakete: RTP-Kopf (12 Byte) + ChaCha20(PCM Big Endian,
  AAD = Kopf[4:12]) + 8 Byte Nonce.
- Live: 4,5-s-TTS an einen HomePod (1. Gen.), 747 Pakete in 5,96 s, 0 verspätet, sauber hörbar.
- Sendetakt (0.13.3, `libs/AirPlayTakt.php`): Pakete dürfen VORLAUF = 50 ms früher gehen, verspätet = mehr als TOLERANZ
  = 0,5 s hinter der Sollzeit. Grund: Windows-Timer 15,6 ms > Paketabstand 8 ms, bis 0.13.2 meldete dort jede Durchsage
  ~50 % verspätete Pakete (Forum #20: 202; Simulation im Prüfstand ergibt genau 202). Sync-Pakete rechnen aus
  startMikro + gesendeten Frames, nicht aus der Uhr — Vorlauf verschiebt die Wiedergabezeit nicht.
  Live 14.12.2026 HomePod Küche (1. Gen., jetzt .61): Gong 339 Pakete in 2,71 s, 0 verspätet, Dietmar: „sauber“.
- Live-Tests über `.tools/test-airplay.php --live <IP>`.

## MRP im AirPlay-Tunnel (20.11.2026, HomePod 1. Gen.)

- Nach der Kopplung: SETUP `isRemoteControlOnly` → eventPort (Event-Kanal), RECORD, SETUP Stream-Typ 130
  (`seed`, `clientTypeUUID` 1910A70F-…) → dataPort; Datenkanal mit HKDF(K, "DataStream-Salt"+seed,
  DataStream-Output/Input-Encryption-Key).
- Datenkanal-Rahmen: 32-Byte-Kopf (Größe, „sync"/„rply", „comm", Folgenummer) + bplist {params:{data}};
  `data` = Protobuf ProtocolMessage mit Varint-Längenpräfix. Anfragen „sync" mit „rply" bestätigen.
- Begrüßung: DEVICE_INFO (Antwort abwarten) → SET_CONNECTION_STATE → CLIENT_UPDATES_CONFIG. Danach liefert
  das Gerät DeviceInfo (deviceUID = Ziel für SET_VOLUME), VolumeDidChange, SetState (Titel im playbackQueue),
  Cover nur nach PLAYBACK_QUEUE_REQUEST (bis ~1 s Verzögerung).
- Live: Titel/Interpret/Album/App/Cover gelesen, Pause/Play, Lautstärke 20 % ↔ 25,6 %, Durchsage pausiert
  die Musik, danach Play + alte Lautstärke → Musik lief hörbar weiter.

## Apple Music starten (20.11.2026, live am HomePod 1. Gen.)

- SEND_COMMAND 48 (SetPlaybackQueue), CommandOptions Feld 15 `systemAppPlaybackQueueData` = **Binär-Plist** nach
  MediaRemote `MRSystemAppPlaybackQueueCreateExternalRepresentation` (dekompiliertes iOS 26.1, GitHub
  EthanArbuckle/iPhone18-3_26.1_23B85_Restore, MediaRemote_05.mm): PQty 3 = Titelliste, PQip sofort, PQri 2,
  PQfn, PQst Song-IDs (Strings), PQfg erster Titel, PQts Zufall (1 aus, 3 Titel), PQtr Wiederholen (1 aus).
  PQis (archiviertes MPIdentifierSet = echte Playlist) nicht nachgebaut.
- Fehlversuche zur Erinnerung: contextID/stationURL → Status 404; Plist mit erfundenen Schlüsseln → Apple Music
  startet irgendeinen Sender (Status 0!) — Status 0 allein beweist nichts, immer den ersten Titel vergleichen.
- Song-IDs: music.apple.com, script#serialized-server-data, contentDescriptor.kind = song → identifiers.storeAdamID.
- Der HomePod nennt seine Musik-App intern „AirMusic" (Bundle com.apple.Music) → Anzeige über APP_NAMEN.

## AirPlay-Klima (Stufe 3, 20.11.2026)

- Modul `AirPlayKlima` (AIRPK, `{EC8A60AD-33DB-41D6-B7B1-0C5363E5DC3A}`), Lib `AirPlayKlimaDaten` (JSON lesen, Zahlen mit
  Einheit/Komma, Kennung aus Name). Auslöse-Variable „Trigger" (Bool, Aktion) → paresys HomeKit-Bridge (Zubehör Switch)
  → Home-Automation „Gerät wird gesteuert/eingeschaltet" → Kurzbefehl „Status abrufen" + „Inhalte von URL abrufen"
  POST an `/hook/airplayklima<ID>?key=…`. WebHook-Eintrag wie RoboHub (WebHook-Control-Property `Hooks`).
- Kurzbefehl-URL: `AirPlayNetz::symconAdresse` wählt Kabel vor WLAN, ohne Docker/libvirt/VPN (live 22.11.2026: LAN .7 +
  WLAN .8, die WLAN-Adresse fiel weg, Kurzbefehl lief 4 h ins Leere). Bei Status 202 nennt das Formular Ursache + URL.
- Vorbild: vdamboeck/homepod-ha-sensors (Home Assistant). Alternativen bewertet: Thermostat-Zieltemperatur über die
  Brücke (10–38 °C, 0,1) wäre möglich, für Feuchte gibt es kein beschreibbares Merkmal → WebHook.

## Sprachausgabe mit Piper (0.5.0, 21.11.2026)

- `libs/AirPlayPiper.php`: Wyoming-Protokoll (OHF-Voice/wyoming event.py) — JSON-Zeile {type, data_length,
  payload_length}, dann Daten, dann Nutzlast. `synthesize {text, voice:{name}}` → audio-start/-chunk (PCM LE)/-stop;
  `describe` → info (nur installed=true anzeigen). wyoming-piper lädt angeforderte Stimmen selbst nach
  (handler.py ensure_voice_exists). Ton als WAV → bestehender Durchsage-Weg.
- Docker `rhasspy/wyoming-piper` (amd64+arm64), `docker_run.sh`: `--uri tcp://0.0.0.0:10200 --data-dir /data` + Argumente.
- Prüfstand mit `.tools/wyoming-attrappe.php`; Mac-Test mit piper-tts 1.8 + wyoming 1.10.2 (Python 3.9) — espeak-ng
  verträgt keinen langen Datenpfad, daher relativ laden.
- Abgelehnt: Symcons TTS-Modul nachbauen (Kern, nutzt Windows-SAPI; Linux hat keine eingebaute Sprachausgabe).

## Geplante Ansagen (0.6.0)

- `libs/AirPlayZeitplan.php`: AirPlayZeitplan (passt/naechste/faellig, minutengenau, Horizont 8 Tage) und
  AirPlayPlatzhalter. Timer „Schedule" wird auf die nächste fällige Minute gestellt (Attribut ScheduleNext),
  RunSchedule spielt fällige Einträge, > 10 min Verspätung wird übersprungen. Gong + Sprache = ein PCM-Strom.
- `.tools/texte-sammeln.php` nimmt auch Vorlagen ohne Buchstaben auf, wenn sie `%1$s` enthalten.

## Warteschlange (0.7.0)

- `AIRP_SayAsync(id, text, volume, chime)` auf Wunsch von WarnHub (Zieltyp „Durchsage", 21.11.2026). Schlange im
  Attribut `Queue`, Semaphore `AIRP_Q_<id>` fürs Einreihen/Entnehmen, `AIRP_QRUN_<id>` gegen zwei gleichzeitige Läufe
  (zweiter Lauf stellt den Timer auf 1 s und kommt wieder). Keine Standardwerte in AIRP_-Funktionen (Symcon-Verhalten
  nicht geprüft).
- **Abnehmer (stabil halten!):** WarnHub 1.23.0 (Zieltyp „Durchsage", ruft `AIRP_SayAsync($id, $text, -1, $gong)` je
  HomePod, erkennt Instanzen nur über die GUID `{2BB8B63A-…}`, true = zugestellt, false → eigener Log-Hinweis) und Automat
  0.2.11 (Meldeweg „Durchsage"). Aufrufform, Parameterreihenfolge und Bedeutung von true/false nicht ändern; neue
  Wünsche nur als zusätzliche Funktion.

## Sprachausgabe-Instanz (0.8.0)

- Modul `AirPlaySprache` (AIRPS, `{1995F9C5-57BE-4CCB-8980-07D0D4E1867E}`), Lib `AirPlayStimmen` (Piper, Azure,
  ElevenLabs, Google; Endpunkte/Köpfe aus den offiziellen Dokus 21.11.2026, im Kopf der Lib zitiert). Alle Dienste
  liefern WAV (Azure riff-24khz-16bit-mono-pcm, ElevenLabs wav_22050, Google LINEAR16 mit WAV-Kopf).
- Schlüssel im Attribut `Keys` (Credentials-Regel), Zwischenspeicher = versteckte Ton-Medien `C<sha256[0:24]>`.
  Gerät holt Ton per `AIRPS_GetSpeech` (Base64); alte Geräte-Property PiperServer bleibt Rückfall.
- Ungetestet mit echten Schlüsseln: Azure/ElevenLabs/Google (nur 401/400 mit falschem Schlüssel geprüft).
- ElevenLabs-Antworten (live 01.12.2026 mit erfundenen Schlüsseln): ungültig = HTTP 400 `detail.status` invalid_api_key,
  ohne `sk_` = 400 invalid_api_key_prefix; 401 = gültiger, aber eingeschränkter Schlüssel (missing_permissions, braucht
  Text to Speech + Voices read). `httpFehler` wertet detail.status aus, `UISaveKey` weist Schlüssel ohne `sk_` ab (0.13.1).
  401 `detected_unusual_activity` = Gratis-Sperre durch ElevenLabs (Forum #15, echter Schlüssel, Stimmenliste ging) → eigene
  Meldung ohne Berechtigungshinweis (0.13.2).

## Geräteerkennung (`libs/AirPlayGeraete.php`)

- Adressen von Hand (0.12.0): Konfigurator-Attribut `ManualHosts`, `AIRPC_AddAddress/RemoveAddress`. Abfrage per
  `GET /info` (AirPlaySitzung::info, Zeitlimit 2 s beim Formular, 5 s beim Hinzufügen); `txtAirPlay` darin ist der
  rohe Bonjour-TXT (Längenbyte + Text) → `AirPlayGeraete::ausInfo` nutzt dieselbe Einordnung wie die Suche (live
  HomePod 1. Gen. 28.11.2026). macOS-AirPlay-Empfänger lauscht ebenfalls auf 7000 (im Prüfstand 127.0.0.1 = „Mac, PIN").

- Aus TXT von `_airplay._tcp`: flags 0x8/0x200 → PIN nötig (LG OLED C9: 0x644), acl=1, act=2, pw/0x80,
  features Bit 43/48 = Kopplung ohne PIN möglich; fehlen beide → nur AirPlay 1 (Apple TV 3).
- Testgeräte: HomePod (1. Gen.), HomePod mini, Apple TV 3, LG OLED C9, Marantz-AV-Receiver. Kein tvOS-Apple-TV
  vorhanden → Companion/MRP fürs Apple TV nur nach Vorlage, Test über Forum-Tester.

## Stereopaar (0.13.0, 29.11.2026, Paar Küche .26 + Kind 1 .25, HomePod 1. Gen.)

- Live belegt: Ein Strom an den Haupt-HomePod spielt nur dort, ein eigener Strom an das Mitglied nur dort (Gegenprobe
  nur an Kind 1). Paar-Erkennung aus mDNS-TXT: Haupt igl=1 + gid + gpn, Mitglied igl=0 + pgid = gid des Haupt-HomePods;
  spontane AirPlay-Gruppe hat keine pgid (`AirPlayGeraete::paarMitglieder`, `einordnen()['paar']`).
- `AirPlayAudioStrom::gemeinsamAbspielen`: gemeinsamer startMikro für alle Ströme (Verfahren wie libraop PR #55, ≈25 ms),
  ein stream_select über alle Sockets; fällt ein Mitglied aus, läuft der Rest weiter (Index 0 wirft).
- `AirPlayAblauf::durchsage(..., $weitere)`: Haupt pausieren → alle koppeln/einrichten → gemeinsam spielen → PAAR_PAUSE 3 s
  → Lautstärke + Play am Haupt. Gehört: 3 Durchläufe ohne Echo (20/30 %). Modulweg mit Musik (Gong + Sprache, 30 %)
  am 29.11. vom Mac aus über `AirPlayAblauf::durchsage` bestätigt: pausiert, beide gespielt, fortgesetzt, Lautstärke zurück.
- Trait `AirPlayGeraetPaar`: Property PairMembers (Hand, hat Vorrang), Attribute PairFound/PairCheckTs, Suche über
  DNS-SD-GUID `{780B2D48-…}` höchstens alle PAAR_SUCHABSTAND = 600 s. Prüfstand: `test-airplay.php --paar <haupt> <mitglied> [%]`.
- Symcon-DNS-SD live gelesen (02.12.2026, #10244): ZC_QueryServiceType → {Name, Type, Domain}; ZC_QueryService[0] →
  {Name, Host, Port, TXTRecords, IPv4, IPv6}; Adresse aus IPv4[0], 18 TXT-Einträge inkl. igl/gid/deviceid → Lesart in
  `paarSuchen` stimmt. Suche über 8 Geräte dauert ~4,6 s. Offen: Paar aus HomePod mini / 2. Gen. ungeprüft.

## Adress-Nachführung (0.14.0, 14.12.2026)

- Anlass: am 14.12. hatten alle vier HomePods neue DHCP-Adressen, Instanzen standen still auf 203.
- Trait `AirPlayGeraetAdresse`: `host()` = Attribut HostFound {eingetragen, aktuell}, solange Property Host = eingetragen;
  Property Host wird nie geschrieben (Store-Regel). `mitNachfuehrung()` (in `mitSperre` und `Update`): nur bei
  AirPlayFehler-Vorlage „connection to …“ → `adresseNachfuehren()` (DNS-SD, `AirPlayGeraete::adresseZu`, höchstens alle
  ADRESS_SUCHABSTAND = 300 s) → ein zweiter Versuch. Geräte-ID: Property DeviceID (Konfigurator) oder Attribut
  DeviceIdLearned (aus `paarSuchen` und `TestConnection`). `netzKandidaten()` ist jetzt die eine DNS-SD-Abfrage für Paar
  und Adresse.
- Live-Abgleich 14.12.2026 per php_eval mit echten Symcon-Daten: DeviceID der Instanzen Küche/Wohnzimmer (vom
  Konfigurator) = Bonjour-deviceid, Suche fand .61/.79 in 4,5 s. Der volle Ablauf im Modul ist nur im Prüfstand geprüft.

## Durchsage-Ergebnis mit Gründen (0.14.1, 15.12.2026)

- `AirPlayAblauf::durchsage` liefert zusätzlich `zustandFehler` (MRP-Zustand vorher nicht lesbar → kein Pausieren,
  Fortsetzen, Lautstärke zurück). `durchsageErgebnis()` (statisch, im Prüfstand) baut Ergebniszeile + Protokoll-Info;
  Protokoll: „40 % · ⚠️ Lautsprecher … nicht erreicht, Wiedergabezustand nicht lesbar“. Anlass Forum #22 (Jochen,
  Paar in VLAN .10, Symcon .20): Mitglied 192.168.10.67 „keine Antwort auf SETUP“, kein Fortsetzen ohne erkennbaren Grund.

## Stereopaar rollenunabhängig (0.15.0, 15.12.2026)

- Live 15.12.2026 (Paar Küche .26 / Kind 1 .27, 1. Gen., 27.3): Wer führt (igl=1), wechselt — nach Radio-Start per Siri
  führte Kind 1. Das Mitglied meldet über MRP einen alten Stand („Apple Music, pausiert“, Lautstärke NULL), nur der
  Führende kennt die Wiedergabe (SWR3, 16,7). Ohne Anhalten mischt der HomePod die Durchsage geduckt über die Musik.
- `AirPlayGeraete::paarGruppe()`: Gruppe = gid (wenn igl=1) bzw. pgid; alle mit igl=1+gid=G oder igl=0+pgid=G.
  PairFound = {selbst, andere[name, adresse, haupt]} (alte Liste weiter lesbar). Rollen: `paarRollenAuffrischen()` fragt
  nur die Paar-Namen per ZC_QueryService ab (0,5–1,5 s je Gerät), höchstens alle PAAR_ROLLEN_ABSTAND = 60 s, auch im
  Update (nur Rollen, keine volle Suche). `steuerHost()` → 4. Parameter von AirPlayAblauf; `mitFernsteuerung($arbeit, $host)`.
- `durchsage()`: Lautstärke NULL beim gelesenen Zustand = Mitglied → übrige Lautsprecher fragen, Führenden nehmen (für
  Hand-Einträge ohne Netzsuche, Forum #22 Jochen). SETUP-Zeitlimit 12 s (`ZEITLIMIT_SETUP`), führender HomePod brauchte
  nach dem Anhalten 3,3–4 s. Hörtest 22:24 aus Sicht der Instanz Küche: beide gespielt, fortgesetzt, Dietmar „beide“.
- Beobachtung danach: Mac-AirPlay aufs Paar spielte einige Minuten nur rechts, dann von selbst wieder beide — Ursache offen.
- `AIRP_Play` meldete Erfolg, startete aber nichts, während Apple Music auch per Siri hakte — nicht weiter verfolgt.
- 22:32: Pause bestätigt, Musik lief hörbar weiter, Durchsage angenommen, aber nicht hörbar (vorher MRP-Lautstärke gesetzt,
  Kopplung einmal ohne Antwort). Seitdem: Pause nachprüfen (2 × 1 s, notfalls zweites Pause, sonst `pauseFehlt` → Hinweis)
  und zweiter Leseversuch. Kompletttest 22:41 (Gong + 18 s Piper-Text, 20 %, Musik per Siri): Dietmar „alles sauber“.
  SETUP beim Führenden schwankt 1,8–6,2 s.

## Paar: Auslassen und Anzeige vom Führenden (0.15.1, 16.12.2026)

- Forum #26 (Jochen, 0.15.0): Anhalten/Fortsetzen geht, Durchsage weiter nur auf einem, „sehr lange Wartezeit“ (12-s-SETUP
  bei jedem Versuch am Mitglied .67 über VLAN), Wunsch Radio-Logo/Sender.
- `PairSkip` {adresse: bis}: nicht erreichte Paar-Lautsprecher PAAR_AUSLASSEN = 1800 s auslassen; `durchsage(..., $weitere,
  $nurSteuerung)` fragt Ausgelassene nur für die Führenden-Suche. ApplyChanges leert PairSkip.
- `LeaderLearned`: `zustand($cover, $andere)` liest beim Steuergerät, bei Lautstärke NULL reihum bei den anderen und liefert
  `steuerHost`; Modul merkt ihn (`fuehrendenMerken`), `steuerHost()` nutzt ihn bei Hand-Einträgen. Netzsuche geht vor.
- Radio-Logo: ob der HomePod bei Radio ein Cover liefert, ist ungeprüft (nur Sendername SWR3 am 15.12. gesehen).

## Diagnose stummer Lautsprecher (0.15.2, 17.12.2026)

- Forum #18/#22/#24/#30 (Jochen, Paar 1. Gen. 27.3 in VLAN .10, Symcon .20, Firewall für beide gleich): Mitglied .67 nimmt
  nie Ton an — auch direkt angesprochen (#18) „keine Antwort auf SETUP“, Kopplung klappt. Kein anderer Absender (#32).
- `AirPlayAudioStrom::setup()` protokolliert Schritt (1 Sitzung / 2 Tonstrom), Dauer, empfangene Zeitabfragen (UDP-NTP vom
  Gerät) und Steuerpakete; vor SETUP 1 die lokale Antwortadresse und den Zeit-Port. `AirPlayAblauf::statusProtokollieren()`
  liest bei nicht erreichten Paar-Lautsprechern GET /info (ohne Kopplung) von allen Beteiligten: statusFlags, TXT-flags,
  Software, gid/pgid, igl. Live nicht geprüft (Mac am 17.12. nicht im Heimnetz).

## Paar-Lautsprecher nur zur Steuerung (0.15.3, 17.12.2026)

- PN Jochen (Thema 145258): .67 nimmt auch allein ohne Paar nie Ton an (SETUP 2 hängt, 0 Zeitabfragen), auch nach Neustart und
  neu angelegtem Paar → gerätespezifisch. Property `PairControlOnly` (Häkchen): `paarAufteilen()` gibt alle Paar-Adressen nur als
  `$nurSteuerung` an `durchsage()` (Führenden-Suche, Anhalten/Fortsetzen), kein Ton, kein PairSkip, keine Warnung.

## Dienstwahl und Zustand (0.15.4, 30.12.2026)

- `AIRPS_UIService($Service)` (onChange der Dienstwahl) blendet Felder per UpdateFormField um; `felderSichtbar()` ist die
  gemeinsame Quelle für Formularaufbau und Umschalten. Bewusst nicht `items` an Select-Optionen: das gibt es erst ab 9.1,
  Mindestversion bleibt 9.0. „Stimmen anzeigen“ und „Sprache erzeugen“ lesen weiter die gespeicherten Eigenschaften.
- „Zustand“: VALUE_PRESENTATION mit OPTIONS statt ENUMERATION (die verlangt laut Doku eine Variablenaktion). Nur bei neuen
  Variablen, vorhandene gehören dem Nutzer. Symcon 10.0 hatte die alte Darstellung auf Privat behalten (29.12.2026).

## Offen / nächste Stufen

- **Ein Kanal-Verteiler für Audio + MRP (Code-Prüfung 22.11.2026, zurückgestellt):** `AirPlayAudioStrom::bedienen` und
  `AirPlayFernsteuerung::bedienen` sind getrennte `stream_select`-Verteiler und setzen beide den Warte-Haken des
  gemeinsamen `AirPlayRtsp`; deshalb braucht eine Durchsage mit Fortsetzen drei Kopplungen (lesen, spielen,
  wiederherstellen). Ziel: ein Verteiler in der Sitzung, bei dem sich Audio-, Event-, Daten- und Feedback-Kanal
  anmelden — eine Sitzung je Durchsage. Ändert das live bestätigte Protokoll → nur mit Hörtest am HomePod.

- MRP (Fernsteuerkanal über AirPlay): Zustand vor der Durchsage lesen, danach Musik fortsetzen und
  Lautstärke zurück; Play/Pause, Titel, Cover. Prüfauftrag: Apple-Music-Playlist starten.
- WarnHub als Push-Ziel (`AIRP_Say`)
  — WarnHub-Änderung als Anfrage an dessen Sitzung.
- Wiedergabe per URL (`/play`): MP3/AAC und Internetradio, das Gerät dekodiert selbst.
- Temperatur/Feuchte HomePod mini über HomeKit-Brücke (Stufe 3).
