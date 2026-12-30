# Changelog

## 0.15.4 (30.12.2026, Store-Beta)

- **Sprachausgabe: passende Felder sofort nach der Dienstwahl.** Wer den Dienst wechselt (Piper, Azure, ElevenLabs, Google),
  sieht die zugehörigen Felder jetzt gleich, nicht erst nach „Änderungen übernehmen“. Ein noch nicht gespeicherter
  Schlüssel im Eingabefeld wird beim Wechsel geleert, damit er nicht beim falschen Dienst landet.
- **Variable „Zustand“ als reine Wertanzeige.** Bisher nutzte sie die Darstellung „Aufzählung“, die laut Symcon-Doku eine
  schaltbare Variable voraussetzt. Das gilt für neu angelegte Geräte; vorhandene Variablen bleiben unverändert und
  funktionieren weiter.

## 0.15.3 (17.12.2026, Store-Beta)

- **Neues Häkchen „Weitere Lautsprecher nur zum Anhalten und Fortsetzen“** im Gerät (Abschnitt Verbindung). Für Stereopaare,
  bei denen ein Lautsprecher den Ton vom Modul nicht annimmt (Forum-Thread 145020, Fall von Jochen): Die Durchsage kommt nur auf
  dem angelegten Lautsprecher, der andere wird aber weiter gefragt, wer die Wiedergabe führt. So hält das Modul die Musik auch
  dann an und setzt sie fort, wenn gerade der andere führt, ohne bei jeder Durchsage auf ihn zu warten und ohne Warnung.

## 0.15.2 (17.12.2026, Store-Beta)

- **Mehr Angaben im Debug-Fenster, wenn ein Lautsprecher den Ton nicht annimmt** (Forum-Thread 145020 #30). Das Modul
  protokolliert jetzt, welcher der beiden Einrichtungsschritte (Sitzung oder Tonstrom) hängt, nach wie vielen Sekunden,
  wie viele Zeitabfragen das Gerät bis dahin geschickt hat und an welche Symcon-Adresse es antworten soll. Bleibt ein
  Lautsprecher eines Stereopaars stumm, stehen zusätzlich die Statuskennungen beider Lautsprecher im Debug-Fenster.
  Am Ablauf ändert sich nichts.

## 0.15.1 (16.12.2026, Store-Beta)

- **Kein Warten mehr auf einen stummen Paar-Lautsprecher** (Forum-Thread 145020 #26). Antwortet ein Lautsprecher des
  Stereopaars bei einer Durchsage nicht, lässt das Modul ihn 30 Minuten aus, statt bei jeder Durchsage bis zu 12 Sekunden
  auf ihn zu warten. Die Ergebniszeile sagt, bis wann. Für die Suche nach dem führenden Lautsprecher fragt das Modul ihn
  trotzdem. Geänderte Einstellungen setzen das zurück.
- **Anzeige vom führenden Lautsprecher auch bei eingetragenen Adressen.** Bisher kamen Titel und Sender (z. B. Radio per
  Siri) bei von Hand eingetragenen Paar-Lautsprechern vom angelegten HomePod, auch wenn der andere führte; dann blieb die
  Anzeige leer. Jetzt merkt sich das Modul, welcher Lautsprecher die Wiedergabe kennt, und fragt dort.

## 0.15.0 (15.12.2026, Store-Beta)

- **Stereopaar: egal, welcher Lautsprecher gerade führt** (Forum-Thread 145020 #22/#24). In einem HomePod-Paar wechselt,
  wer die Wiedergabe führt, zum Beispiel nach einem Siri-Befehl am anderen Lautsprecher. Bisher fand das Gerät dann kein
  Paar mehr (Durchsage nur auf einem Lautsprecher) und las beim anderen einen veralteten Zustand: Laufende Musik oder
  Radio wurde nicht erkannt, nicht fortgesetzt und die Lautstärke nicht zurückgestellt. Jetzt erkennt das Modul das Paar
  unabhängig von der Rolle, prüft höchstens einmal pro Minute, wer führt, und schickt Anhalten, Fortsetzen und Lautstärke
  dorthin. Die Anzeige der laufenden Wiedergabe kommt ebenfalls vom führenden Lautsprecher.
- **Von Hand eingetragene Lautsprecher:** Meldet der angelegte HomePod keine Lautstärke, fragt das Modul vor der Durchsage
  die anderen Lautsprecher des Paars und steuert über den, der die Wiedergabe kennt.
- **Mehr Zeit beim Einrichten des Tons:** bis 12 statt 5 Sekunden. Der führende HomePod brauchte im Test kurz nach dem
  Anhalten über 3 Sekunden; über VLAN-Grenzen kann das länger dauern. Die Dauer steht im Debug.
- **Anhalten wird nachgeprüft:** Bestätigt der HomePod „Pause“, spielt aber weiter, nimmt er die Durchsage an, ohne sie
  hörbar abzuspielen (live beobachtet). Das Modul prüft nach dem Anhalten, schickt „Pause“ notfalls ein zweites Mal und
  meldet es in Ergebnis und Protokoll, wenn die Musik trotzdem weiterläuft.
- **Zweiter Versuch beim Lesen des Zustands:** Antwortet der HomePod vor der Durchsage einmal nicht, versucht das Modul es
  noch einmal, statt auf Anhalten, Fortsetzen und Lautstärke zu verzichten.
- Hörtest 15.12.2026 am Paar aus zwei HomePods (1. Generation, Software 27.3): Musik angehalten, Gong und 18 s Sprechtext
  auf beiden, Musik und Radio danach mit der alten Lautstärke fortgesetzt.

## 0.14.1 (15.12.2026, Store-Beta, Stable im Review)

- **Durchsage-Ergebnis nennt, warum Musik nicht angehalten oder fortgesetzt wurde** (Forum-Thread 145020 #22). Konnte
  das Gerät den Wiedergabezustand vor der Durchsage nicht lesen, hat es Pausieren, Fortsetzen und das Zurückstellen der
  Lautstärke übersprungen, und der Grund stand bisher nur im Debug-Fenster. Jetzt steht er in der Ergebniszeile. Das
  Durchsage-Protokoll zeigt neben der Lautstärke kurz, was nicht geklappt hat (Lautsprecher nicht erreicht, Zustand
  nicht lesbar, Zurückstellen fehlgeschlagen).

## 0.14.0 (14.12.2026, Store-Beta, Stable im Review)

- **Neue IP-Adresse? Das Gerät findet seinen HomePod selbst wieder.** Bekommt ein HomePod vom Router eine neue Adresse,
  fiel die Instanz bisher ohne Hinweis aus (bei mir am 14.12. alle vier HomePods auf einmal). Jetzt sucht das Gerät bei
  einem gescheiterten Verbindungsaufbau über Symcons DNS-SD-Instanz nach seiner Geräte-ID, nutzt die neue Adresse sofort
  und versucht die Aktion noch einmal. Das Formular und das Meldungsfenster nennen die neue Adresse; die eingetragene
  Adresse bleibt unverändert, bis du sie selbst änderst. Gesucht wird höchstens alle 5 Minuten. HomePods in einem anderen
  VLAN findet die Netzsuche nicht — dort hilft weiter nur eine feste Adresse im Router.
- Instanzen ohne Geräte-ID vom Konfigurator lernen sie beim Verbindungstest oder bei der Stereopaar-Suche.

## 0.13.3 (14.12.2026, Store-Beta, Stable im Review)

- **Keine Fehlwarnung „Pakete kamen zu spät" mehr unter Windows** (Forum-Thread 145020 #20). Das Modul schickt den Ton
  in Paketen von knapp 8 ms. Windows weckt ein wartendes Programm aber nur etwa alle 15,6 ms; dadurch ging bisher
  ungefähr jedes zweite Paket ein paar Millisekunden zu spät raus und jede Durchsage meldete mögliche Aussetzer, obwohl
  der HomePod 1,5 Sekunden puffert und nichts zu hören war. Jetzt darf ein Paket bis zu 50 ms früher gehen, und als
  verspätet zählt nur noch, was mehr als eine halbe Sekunde hinterherhinkt. Ein wirklich ausgelastetes System wird
  weiter gemeldet.

## 0.13.2 (02.12.2026, Store-Beta und Stable)

- ElevenLabs: Sperrt ElevenLabs den kostenlosen Tarif wegen „ungewöhnlicher Aktivität" (HTTP 401, Forum-Thread 145020 #15),
  sagt die Meldung das jetzt klar: Der Schlüssel ist in Ordnung, helfen nur ein bezahlter Tarif oder eine andere
  Internetadresse. Bisher hing an jeder 401-Meldung der irreführende Hinweis auf fehlende Berechtigungen; der steht jetzt
  nur noch dort, wo wirklich eine Berechtigung fehlt.

## 0.13.1 (01.12.2026, Store-Beta)

- **ElevenLabs: verständliche Meldungen beim Schlüssel** (Forum-Thread 145020 #13). Wer statt des Schlüssels dessen
  Kennung einträgt, bekommt beim Speichern sofort den Hinweis, dass Schlüssel mit `sk_` beginnen und nur einmal beim
  Erstellen angezeigt werden. Lehnt ElevenLabs einen Schlüssel ab (HTTP 401), nennt die Meldung jetzt die Begründung
  von ElevenLabs und die nötigen Berechtigungen „Text to Speech" und „Voices" (Lesen). Ein unbekannter Schlüssel (HTTP 400)
  wird auf Deutsch gemeldet.
- Hinweis im Panel Sprachdienst: welche Berechtigungen der ElevenLabs-Schlüssel braucht.

## 0.13.0 (29.11.2026, Store-Beta)

- **Durchsagen am Stereopaar spielen auf beiden Lautsprechern** (Forum-Thread 145020 #11). Bisher kam der Ton nur aus
  dem Haupt-HomePod. Jetzt bekommt jeder Lautsprecher des Paars seinen eigenen Strom, alle mit derselben Startzeit, so
  dass sie gleichzeitig spielen (am Paar aus zwei HomePods 1. Generation gehört, 29.11.2026: kein Echo, Musik danach
  auf beiden fortgesetzt, Lautstärke zurück). Ablauf: laufende
  Musik am Paar anhalten, Durchsage an beide, 3 Sekunden warten, Lautstärke und Wiedergabe am Haupt-HomePod
  wiederherstellen. Ist der zweite Lautsprecher nicht erreichbar, spielt die Durchsage trotzdem auf dem Haupt-HomePod,
  das Ergebnis nennt den fehlenden.
- Den zweiten Lautsprecher findet das Gerät über die Netzsuche (Symcons DNS-SD-Instanz, Bonjour-Einträge igl/gid/pgid),
  höchstens alle 10 Minuten neu. Für HomePods in einem anderen VLAN gibt es das Feld „Weitere Lautsprecher eines
  Stereopaars" (IP-Adressen) und den Knopf „🔍 Stereopaar suchen" mit Statuszeile.
- Konfigurator: Die Spalte „Gerätetyp" kennzeichnet Haupt- und zweiten Lautsprecher eines Stereopaars.
- Debug-Fenster: Beim Aufbau des Fernsteuerkanals steht die vollständige Geräteinfo des HomePods.
- README: Abschnitt Stereopaar; Betrieb über VLAN-Grenzen im Forum bestätigt; AirPlay-Klima am HomePod mini 2 bestätigt.

## 0.12.2 (28.11.2026, Store-Beta)

- **HomePod mini 2 am echten Gerät geprüft** (28.11.2026, audioOS 27.0): Kennung AudioAccessory11,1 bestätigt,
  Kopplung ohne PIN, Durchsage mit Gong (0 verspätete Pakete), Musik pausiert und läuft danach mit alter Lautstärke
  weiter, Titel, Interpret und Cover werden gelesen. Der Konfigurator zeigt beim mini 2 jetzt „✅ ja". AirPlay-Klima am
  mini 2 ist noch nicht geprüft.

## 0.12.1 (28.11.2026, Store-Beta, erste Stable im Review)

- Der Konfigurator kennt den **HomePod mini 2** (Oktober 2026, Kennung AudioAccessory11,1) und legt ihn mit Anzeige und
  Steuerung an. Bisher wäre er als fremdes Gerät ohne Steuerung angelegt worden.
- Die Spalte „Durchsage" sagt „✅ ja" nur noch bei den am echten Gerät geprüften Modellen (HomePod 1. Generation,
  HomePod mini). HomePod (2. Generation) und HomePod mini 2 stehen auf „⚠️ ungeprüft", bis ein Tester sie bestätigt.

## 0.12.0 (28.11.2026, Store-Beta)

- Neu im **Konfigurator: Geräte per IP-Adresse hinzufügen**, für HomePods, die die Suche nicht erreicht (anderes
  VLAN, VPN, Symcon in Docker ohne Host-Netz; Forum-Thread 145020 #7). Der Konfigurator fragt das Gerät direkt
  (GET /info, ohne Kopplung und ohne Ton), ordnet es wie ein gefundenes ein und bietet „Erstellen" an. Die Adressen
  werden gemerkt und bei jeder Suche wieder gefragt; nicht erreichbare stehen mit „nicht erreichbar" in der Liste.
- README: Abschnitt zu HomePods in anderen VLANs mit den nötigen Firewall-Freigaben.

## 0.11.6 (25.11.2026, Store-Beta)

- Das Cover-Medium eines AirPlay-Geräts bekommt beim Anlegen ein unsichtbares Platzhalterbild. Bisher zeigte die
  Konsole „Datei nicht vorhanden", bis der HomePod zum ersten Mal etwas mit Cover abspielte (Forum-Thread 145020 #4).
  Bestehende Instanzen ohne Cover-Datei bekommen den Platzhalter beim nächsten Übernehmen bzw. Modul-Update. Auch
  Titel ohne Bild (Radio, Podcast) setzen jetzt den Platzhalter statt einer leeren Datei; die Kachel zeigt dann ♪.

## 0.11.5 (25.11.2026, Store-Beta)

- **Korrektur:** Ein neues AirPlay-Gerät ließ sich nicht anlegen („Konnte Instanz nicht erstellen … Datei
  #AirPlayCover_….jpg existiert nicht", Symcon 9.0 und 9.1, Forum-Thread 145020). Das Cover-Medium hat beim Anlegen
  noch keine Datei; das Modul liest Medien jetzt nur noch, wenn die Datei vorhanden ist (auch bei AnnounceMedia und
  im Zwischenspeicher der Sprachausgabe). Bestehende Instanzen waren nicht betroffen.
- Objektbaum, Spalte „Typ“: lesbare Modulnamen („AirPlay-Steuerung Gerät“, „… Konfigurator“, „… Sprachausgabe“,
  „… Klima“) über locale.json; die technischen Namen bleiben unverändert.

## 0.11.4 (23.11.2026, Store-Beta)

- Formular: Der Forum-Thread steht jetzt immer im Panel „Dokumentation & Hilfe" — auch in Instanzen, in denen der
  Rückmelde-Hinweis weggeklickt wurde. Der Hinweis selbst erscheint mit dem neuen Rückmeldeweg einmal wieder in jeder
  Instanz.

## 0.11.3 (23.11.2026, Store-Beta 21814)

- Formular, Panel „Rückmeldung": Rückmeldungen und Fehlerberichte gehen jetzt über den Forum-Thread (Knopf „Zum
  Forum-Thread", Thread 145020) statt über GitHub-Issues. README mit Abschnitt „Rückmeldungen".

## 0.11.2 (23.11.2026, Store-Beta 21813)

- Store-Vorbereitung: englische Suchnamen der Module (AirPlay Device, AirPlay Climate, AirPlay Speech Output,
  AirPlay Configurator), Erklärung der WebHook-Anmeldung im Code, Raumklima-Meldungen erst nach vollständigem
  Symcon-Start, README-Status nennt, was bisher nur im Prüfstand lief.

## 0.11.1 (23.11.2026)

- Korrektur Apple Music: Ein Album-Link mit ausgewähltem Lied (`…/album/…?i=1440771270`, so teilt die Apple-Music-App
  ein einzelnes Lied) startet jetzt genau dieses Lied, danach folgt das Album. Bisher lief das ganze Album, mit „Zufall“
  ab einem beliebigen Titel. Zufall gilt jetzt erst ab dem zweiten Titel (live geprüft am HomePod, 23.11.2026).

## 0.11.0 (23.11.2026)

- Neu in der Kachel: **Als Nächstes** — die nächste geplante Ansage (Platzhalter für diesen Zeitpunkt ersetzt) oder der
  nächste Wecker mit Uhrzeit („heute 14:00", „morgen 06:30").
- Neu in der Kachel: **Raumklima** — Temperatur und Luftfeuchte aus zwei wählbaren Variablen (z. B. AirPlay-Klima)
  rechts neben dem Titel; neue Werte erscheinen sofort (Meldung VM_UPDATE), nicht erst bei der nächsten Abfrage.
- Neu: **Cover-Größe** einstellbar (ausgeblendet, klein, mittel, groß; Standard klein wie bisher).
- Apple Music: Hinweis, dass das Abspielfeld nichts speichert — Favoriten gehören in die Liste darüber.

## 0.10.1 (23.11.2026)

- Kachel: übernimmt ab Symcon 9.1 die Abstände der Kachel-Visualisierung (`--margin-*`). Der Kacheltitel überdeckt
  den Liedtitel nicht mehr, und bei ausgeblendetem Titel rückt der Inhalt nach oben. Ältere Versionen: 14 px wie bisher.

## 0.10.0 (22.11.2026)

- Neu: **Anwesenheit** im AirPlay-Gerät — Anwesenheitsvariable (wahr oder > 0 = jemand zu Hause). Geplante Ansagen
  und Wecker entfallen bei Abwesenheit (Haken, Standard an); Durchsagen anderer Module über `AIRP_SayAsync`
  (WarnHub, Automat) nur auf Wunsch (Haken, Standard aus — Warnungen kommen sonst immer). Skript, Formular und
  Kachel sprechen immer. Ausgelassene Durchsagen stehen mit ⏸️ im Protokoll.
- Neu: **AirPlay-Klima meldet einen Ausfall** — beim Wechsel auf „Seit einiger Zeit keine Werte" einmal ein Eintrag im
  Meldungen-Fenster und, wenn gewählt, eine Push-Mitteilung an eine Kachel-Visualisierung (`VISU_PostNotificationEx`)
  oder ein WebFront (`WFC_PushNotification`); ebenso einmal, wenn die Werte wieder kommen.

## 0.9.1 (22.11.2026)

- Fix: AirPlay-Klima wählt für die Kurzbefehl-URL die Kabel-Adresse von Symcon vor WLAN und übergeht virtuelle Netze
  (Docker, libvirt, VPN). Vorher die erste Adresse der Liste — live fiel eine WLAN-Adresse weg, und der Kurzbefehl lief
  ins Leere.
- Neu: Bei „Seit einiger Zeit keine Werte" nennt das Formular die häufigste Ursache (geänderte Adresse) und die URL,
  die der Kurzbefehl verwenden muss.

## 0.9.0 (22.11.2026)

- Neu: **Wecker** — Liste im Gerät: Uhrzeit, Tage, Playlist (Link oder Favorit), Lautstärke steigt von Start auf Ende
  über einstellbare Minuten (Schritt alle 20 s), danach optionaler Gruß. Pausieren beendet den Anstieg.
- Neu: **Klänge** Gong, Türklingel, Hinweiston, Alarm (`AIRP_PlaySound`); geplante Ansagen wählen den Klang davor
  (Spalte „Klang" ersetzt „Gong" — bestehende Zeilen mit Gong bleiben beim Gong, bis die Liste neu gespeichert wird).
- Neu: **Nachtgrenze** für alle Durchsagen (Stundenfenster, Höchstlautstärke).
- Neu: **Gruppen-Durchsage** `AIRPS_SayGroup(id, gruppe, text, lautstärke, gong)` und Feld „Gruppen" im Gerät;
  Sprache wird einmal erzeugt und je Gerät eingereiht.
- Neu: **Player-Kachel** (Cover, Titel, Steuerung, Lautstärke, Favoriten, schnelle Ansage) und Favoritenliste.
- Neu: **Durchsage-Protokoll** (letzte 20) im Formular.
- Umbau: AirPlay-Gerät in Klasse + vier Traits (Durchsage, Wiedergabe, Zeitplan, Oberfläche); gemeinsamer
  HTTP-Baustein; Sprechtext-Regel an einer Stelle; Übersetzungen mit Merkliste. Interne Timer laufen über
  `RequestAction` — die öffentlichen Funktionen `AIRP_RunQueue` und `AIRP_RunSchedule` entfallen (nur intern genutzt).
- Prüfstand: neuer Modulprüfstand `.tools/test-module.php` mit Symcon-Attrappe (Gerät und Sprachausgabe offline).
- Fix (Code-Prüfung): WAV-Umrechnung blockweise — eine 60-s-Ansage brauchte bis zu ~300 MB Speicher, jetzt ~24 MB;
  Ergebnis bitgenau wie vorher (36 Formate verglichen).
- Fix: Scheitert nach einer Durchsage das Fortsetzen oder Zurückstellen der Lautstärke, gilt die Durchsage trotzdem
  als gespielt (Hinweis statt Fehler).
- Fix: Titel ohne Cover (Radio, Podcast) lösten bei jeder Abfrage eine Cover-Anfrage mit bis zu 3 s Wartezeit aus.
- Fix: RTSP-Antworten werden über die CSeq zugeordnet; Rahmen-Entschlüsselung ohne quadratisches Umkopieren; ohne
  Fernsteuerkanal sofort ein klarer Fehler statt Warten.
- Neu: Port je Gerät (aus der Netzwerksuche übernommen, Standard 7000) für AirPlay-Empfänger anderer Hersteller.
- Umbau: Absender-Angaben in `AirPlayAbsender` (Werte unverändert), letztes Ergebnis strukturiert gespeichert,
  alter Piper-Weg über denselben Sprachdienst wie die Sprachausgabe, Kachel nur bei Änderung senden, AirPlay-Klima
  schaltet intern über `RequestAction` (`AIRPK_TriggerOff` entfällt; `AIRPK_Trigger` bleibt).

## 0.8.0 (21.11.2026)

- Neu: Modul „AirPlay-Sprachausgabe" (`AIRPS`) — eine Instanz für alle HomePods: Sprachdienst Piper (eigenes Netz),
  Microsoft Azure, ElevenLabs oder Google Cloud; Schlüssel als Attribut (nicht im Formular, nicht im Export);
  „Stimmen anzeigen", Probeerzeugung; Zwischenspeicher für gleiche Texte (versteckte Ton-Medien, Höchstzahl
  einstellbar). Skriptfunktionen `AIRPS_GetSpeech`, `AIRPS_GetLastError`, `AIRPS_ClearCache`.
- Geändert: Das AirPlay-Gerät wählt im Panel „Sprachausgabe" eine AirPlay-Sprachausgabe-Instanz. Die direkte
  Piper-Einstellung aus 0.5.0–0.7.0 gilt weiter, solange keine Instanz gewählt ist, und wird nur noch angezeigt,
  wenn sie ausgefüllt ist.
- Fix: Die Rückfrage „Neuen Schlüssel erzeugen?" bei AirPlay-Klima war nicht übersetzt (Textprüfung erfasst jetzt
  auch `confirm`).

## 0.7.0 (21.11.2026)

- Neu: `AIRP_SayAsync(id, text, lautstärke, gong)` — Durchsage einreihen und sofort zurückkehren. Je Gerät eine
  Warteschlange (höchstens 10, ältere als 10 Minuten verfallen), abgearbeitet der Reihe nach vom Timer „Queue";
  mit Gong davor auf Wunsch. Anlass: WarnHub soll Warnungen ansagen, ohne in seinem Abfragelauf zu warten.

## 0.6.0 (21.11.2026)

- Neu: Geplante Ansagen — Liste im HomePod-Gerät: jede volle oder halbe Stunde in einem Stundenfenster (auch über
  Mitternacht) oder täglich zu einer Uhrzeit; jeden Tag, Mo–Fr oder Sa–So; eigene Lautstärke, Gong davor. Ein
  Timer der Instanz weckt genau zur nächsten Ansage (kein Ereignis, kein Minutentakt).
- Neu: Platzhalter in Ansagetexten, auch für `AIRP_Say`: `{uhrzeit}`/`{time}`, `{wochentag}`/`{weekday}`,
  `{datum}`/`{date}`, `{var:ID}` (formatierter Wert einer Variable).

## 0.5.0 (21.11.2026)

- Neu: Sprachausgabe — `AIRP_Say(id, text)` und `AIRP_SayEx(id, text, lautstärke)` lesen Text auf dem HomePod vor.
  Die Stimme liefert ein Piper-Server im eigenen Netz (Wyoming-Protokoll, z. B. Docker-Container
  rhasspy/wyoming-piper), rein in PHP angebunden, ohne Konto und ohne Cloud. Panel „Sprachausgabe (Piper)" mit
  Server, Stimme, „Stimmen anzeigen" und Testtext; Anleitung für Portainer in der README.

## 0.4.3 (21.11.2026)

- Geändert: Anleitung für den Kurzbefehl auf POST mit JSON-Anfragetext umgestellt (live erprobt am HomePod mini).
  Werte als URL-Parameter gingen verloren: Der Kurzbefehl setzt „22,4 °C" mit Leerzeichen ein, die URL endete dort.
  Das URL-Feld im Formular enthält jetzt nur noch die Adresse mit Schlüssel. Neuer Schritt D2: Fehlersuche über das
  Debug-Fenster.
- Fix: Schlüssel im JSON werden ohne Leerzeichen und angehängtes „=“/„:“ gelesen (`"temperature ="` zählt
  wie `"temperature"`).

## 0.4.2 (21.11.2026)

- Geändert: AirPlay-Klima meldet während der Einrichtung keinen Fehler mehr. Solange noch kein HomePod Werte
  geschickt hat (oder alle Raum-Variablen gelöscht sind), zeigt das Formular den Hinweis „Noch keine Werte
  empfangen" und die Anleitung bleibt aufgeklappt; „Seit einiger Zeit keine Werte" erst, wenn ein HomePod schon
  gemeldet hat.
- Neu: Das Debug-Fenster von AirPlay-Klima zeigt jeden WebHook-Aufruf im Rohformat (ohne Schlüssel) — hilft,
  wenn ein Messwert nicht ankommt.

## 0.4.1 (21.11.2026)

- Neu: Der WebHook von AirPlay-Klima nimmt die Werte auch als URL-Parameter an
  (`…&name=Schlafzimmer&temperature=…&humidity=…`) — der Kurzbefehl braucht damit nur noch eine Aktion
  „Inhalte von URL abrufen" ohne JSON.
- Geändert: Anleitung im Formular Schritt für Schritt mit den echten Bezeichnungen der HomeKit-Brücke
  (Liste „Geräte", Typ „Zwischenstecker", „VariablenID").
- Fix: Die Liste der HomePods zeigt nur noch Räume, deren Variablen existieren (gelöschte Räume verschwinden).

## 0.4.0 (21.11.2026)

- Neu: Modul „AirPlay-Klima" (`AIRPK`) — Temperatur und Luftfeuchte von HomePod mini / HomePod (2. Gen.) als
  Variablen. Auslöse-Schalter „Messung anstoßen" (über die HomeKit-Brücke in Apple Home), WebHook mit geheimem
  Schlüssel, Variablen je HomePod beim ersten Empfang, Status „Seit einiger Zeit keine Werte" nach drei Abständen.
  Anleitung für die Apple-Home-Automation im Formular.

## 0.3.0 (20.11.2026)

- Neu: `AIRP_PlayPlaylist(id, link, zufällig)` startet Apple Music auf dem HomePod — Teilen-Link einer Playlist oder
  eines Albums (music.apple.com) oder Song-IDs; Titelliste wird von der öffentlichen Seite gelesen (höchstens 300).
  Formular: Feld „Apple-Music-Link" mit „Zufällig" und „🎵 Abspielen".
- Geändert: App-Anzeige „Apple Music" statt des internen HomePod-Namens „AirMusic"; bei mehreren Playern zählt die
  jüngste Meldung.

## 0.2.0 (20.11.2026)

- Neu: Anzeige der Wiedergabe über MRP im AirPlay-Tunnel — Zustand, Titel, Interpret, Album, App, Lautstärke
  und Cover als Variablen/Medienobjekt, Abfrage im einstellbaren Abstand (Standard 15 s).
- Neu: Steuerung — `AIRP_Play/Pause/Stop/Next/Previous`, `AIRP_SetVolume`, `AIRP_Update`; Variablen „Steuerung"
  und „Lautstärke" im WebFront bedienbar.
- Neu: Nach einer Durchsage wird vorher laufende Musik fortgesetzt und die Lautstärke zurückgestellt
  (abschaltbar).
- Neu: Status 203 „Gerät nicht erreichbar", Meldung nur beim Wechsel.

## 0.1.0 (20.11.2026)

- Neu: Durchsagen auf HomePods über AirPlay 2 in reinem PHP (`AIRP_AnnounceMedia`, `AIRP_AnnounceWave`,
  jeweils mit `…Ex` für eigene Lautstärke), Gong (`AIRP_PlayChime`), Verbindungstest ohne Ton.
- Neu: WAV-Umrechnung in PHP (beliebige Abtastrate, Mono/Stereo, 8–32 Bit → 44,1 kHz Stereo).
- Neu: AirPlay-Konfigurator mit Einordnung je Gerät (HomePod, Apple TV, Fremdgerät) und Spalte „Durchsage".
