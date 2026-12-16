<?php

declare(strict_types=1);

require_once __DIR__ . '/AirPlayGeraete.php';

// ===========================================================================
// AirPlay-Gerät: Stereopaar (ab 0.13.0, Forum 145020 #11).
//
// Ein Strom an den Haupt-HomePod eines Paars spielt nur dieser (live belegt
// 29.11.2026). Die Durchsage geht deshalb zusätzlich an die übrigen
// Lautsprecher. Deren Adressen: von Hand eingetragen (PairMembers, z. B. bei
// HomePods in einem anderen VLAN) oder aus der Netzsuche — Symcons DNS-SD-
// Instanz, Regel in AirPlayGeraete::paarMitglieder(). Das Suchergebnis steht
// im Attribut PairFound und wird höchstens alle PAAR_SUCHABSTAND Sekunden
// erneuert, damit eine Durchsage nicht auf die Suche wartet.
// Ab 0.15.0 rollenunabhängig (AirPlayGeraete::paarGruppe): Im Paar wechselt,
// wer führt. PairFound = {selbst, andere} mit Rolle; die Rollen frischt eine
// gezielte Abfrage nur der Paar-Namen höchstens alle PAAR_ROLLEN_ABSTAND
// Sekunden auf (~1 s). Zustand, Befehle und Lautstärke gehen an den
// führenden Lautsprecher (steuerHost).
// ===========================================================================

trait AirPlayGeraetPaar
{
    // ------------------------------------------------------------------ Formular

    /** Formular-Knopf: jetzt im Netz nach den übrigen Lautsprechern des Paars suchen. */
    public function UIPair(): void
    {
        $this->paarSuchen();
        $text = $this->paarAnzeige();
        $this->UpdateFormField('PairStatus', 'caption', $text);
        echo $text;
    }

    /** Zeile im Formular: was das Modul über das Stereopaar weiß. */
    private function paarAnzeige(): string
    {
        $hand = $this->paarHandAdressen();
        if ($hand !== []) {
            return AirPlayText::t('🔊 Announcements also go to: %s (entered).', implode(', ', $hand));
        }
        $gefunden = $this->paarGefunden();
        if ($gefunden !== []) {
            return AirPlayText::t('🔊 Stereo pair found — announcements also go to: %s.', implode(', ', array_map(
                fn (array $m): string => $m['name'] . ' (' . $m['adresse'] . ($m['haupt'] ? ', ' . AirPlayText::t('leads playback') : '') . ')',
                $gefunden
            )));
        }
        if ($this->ReadAttributeInteger('PairCheckTs') === 0) {
            return AirPlayText::t('ℹ️ Not searched for a stereo pair yet.');
        }
        return IPS_GetInstanceListByModuleID(self::GUID_DNSSD) === []
            ? AirPlayText::t('ℹ️ No DNS-SD instance — the module cannot find a stereo pair by itself. Enter the address of the second speaker if this HomePod is part of a pair.')
            : AirPlayText::t('ℹ️ No stereo pair found (single speaker, or the second speaker is not visible in the network search).');
    }

    // ------------------------------------------------------------------ Adressen

    /** Adressen der übrigen Lautsprecher für eine Durchsage: eingetragen, sonst aus der Netzsuche. */
    private function paarAdressen(): array
    {
        $hand = $this->paarHandAdressen();
        if ($hand !== []) {
            return $hand;
        }
        $this->paarAktuellHalten();
        return array_column($this->paarGefunden(), 'adresse');
    }

    /**
     * Netzsuche nach PAAR_SUCHABSTAND erneuern; bei bekanntem Paar die Rollen nach PAAR_ROLLEN_ABSTAND.
     * $nurRollen: im regelmäßigen Abgleich keine volle Suche über alle Geräte (~4,5 s), nur die Paar-Rollen.
     */
    private function paarAktuellHalten(bool $nurRollen = false): void
    {
        if (!$nurRollen && time() - $this->ReadAttributeInteger('PairCheckTs') >= self::PAAR_SUCHABSTAND) {
            $this->paarSuchen();
        } elseif ($this->paarGefunden() !== [] && time() - $this->ReadAttributeInteger('PairRoleTs') >= self::PAAR_ROLLEN_ABSTAND) {
            $this->paarRollenAuffrischen();
        }
    }

    /**
     * Gerät für Zustand, Befehle und Lautstärke: der gerade führende Lautsprecher des Paars, sonst dieses Gerät.
     * Netzsuche kennt die Rolle; bei von Hand eingetragenen Lautsprechern zählt der zuletzt über MRP gefundene
     * (Attribut LeaderLearned, ab 0.15.1 — Forum #26: Anzeige blieb leer, weil sie vom Mitglied kam).
     */
    private function steuerHost(): string
    {
        if ($this->paarHandAdressen() === []) {
            foreach ($this->paarGefunden() as $m) {
                if ($m['haupt']) {
                    return $m['adresse'];
                }
            }
        }
        $gelernt = $this->ReadAttributeString('LeaderLearned');
        return $gelernt !== '' && in_array($gelernt, $this->paarSteuerKandidaten(), true) ? $gelernt : $this->host();
    }

    /** Alle übrigen Lautsprecher des Paars (eingetragen oder gefunden), auch gerade ausgelassene. */
    private function paarSteuerKandidaten(): array
    {
        $hand = $this->paarHandAdressen();
        return $hand !== [] ? $hand : array_column($this->paarGefunden(), 'adresse');
    }

    /** Vom Ablauf gefundenen führenden Lautsprecher merken (leer = dieses Gerät). */
    private function fuehrendenMerken(string $host): void
    {
        $neu = $host === $this->host() ? '' : $host;
        if ($neu !== $this->ReadAttributeString('LeaderLearned')) {
            $this->WriteAttributeString('LeaderLearned', $neu);
            $this->SendDebug('Stereopaar', 'führt die Wiedergabe: ' . ($host !== '' ? $host : '?'), 0);
        }
    }

    /**
     * Paar-Lautsprecher, die gerade ausgelassen werden: antworteten bei einer Durchsage nicht (ab 0.15.1, Forum #26 —
     * sonst wartet jede Durchsage bis zum SETUP-Zeitlimit). @return array<string,int> Adresse => ausgelassen bis
     */
    private function paarAusgelassen(): array
    {
        $liste = json_decode($this->ReadAttributeString('PairSkip'), true);
        return is_array($liste) ? array_filter(array_map('intval', $liste), fn (int $bis): bool => $bis > time()) : [];
    }

    /** Nach einer Durchsage: nicht erreichte auslassen, erreichte wieder aufnehmen. */
    private function paarAuslassenMerken(array $versucht, array $nichtErreicht): void
    {
        $liste = $this->paarAusgelassen();
        foreach ($versucht as $h) {
            if (isset($nichtErreicht[$h])) {
                $liste[$h] = time() + self::PAAR_AUSLASSEN;
            } else {
                unset($liste[$h]);
            }
        }
        $this->WriteAttributeString('PairSkip', (string)json_encode($liste));
    }

    /** @return list<string> */
    private function paarHandAdressen(): array
    {
        $teile = preg_split('/[\s,;]+/', trim($this->ReadPropertyString('PairMembers'))) ?: [];
        return array_values(array_unique(array_filter($teile, fn (string $a): bool => $a !== '' && $a !== $this->host())));
    }

    /**
     * Übrige Lautsprecher des Paars. PairFound bis 0.14.x: Liste ohne Rolle; ab 0.15.0: {selbst, andere}.
     * @return list<array{name:string, adresse:string, haupt:bool}>
     */
    private function paarGefunden(): array
    {
        $daten = json_decode($this->ReadAttributeString('PairFound'), true);
        $liste = is_array($daten) ? ($daten['andere'] ?? (array_is_list($daten) ? $daten : [])) : [];
        $out = [];
        foreach ($liste as $m) {
            if (is_array($m) && isset($m['adresse'], $m['name'])) {
                $out[] = ['name' => (string)$m['name'], 'adresse' => (string)$m['adresse'], 'haupt' => (bool)($m['haupt'] ?? false)];
            }
        }
        return $out;
    }

    /** Eigener Name in der Netzsuche (für die gezielte Rollen-Abfrage), leer wenn unbekannt. */
    private function paarEigenerName(): string
    {
        $daten = json_decode($this->ReadAttributeString('PairFound'), true);
        return is_array($daten) ? (string)($daten['selbst']['name'] ?? '') : '';
    }

    /** Netzsuche nach den übrigen Lautsprechern; Ergebnis ins Attribut PairFound. Ohne DNS-SD: leer. */
    private function paarSuchen(): void
    {
        $this->WriteAttributeInteger('PairCheckTs', time());
        if ($this->host() === '') {
            $this->WriteAttributeString('PairFound', '[]');
            return;
        }
        $this->paarAuswerten($this->netzKandidaten(), true);
    }

    /** Nur die Paar-Lautsprecher gezielt abfragen und die Rollen erneuern (~1 s statt ~4,5 s für alle Geräte). */
    private function paarRollenAuffrischen(): void
    {
        $this->WriteAttributeInteger('PairRoleTs', time());
        $namen = array_filter(array_merge([$this->paarEigenerName()], array_column($this->paarGefunden(), 'name')));
        $kandidaten = $this->netzKandidaten(array_values($namen));
        if (count($kandidaten) === count($namen) && $namen !== []) {
            $this->paarAuswerten($kandidaten, false);
        }
    }

    /** Paar aus den Kandidaten bestimmen und speichern. $alle = volle Netzsuche (dann auch „kein Paar“ speichern). */
    private function paarAuswerten(array $kandidaten, bool $alle): void
    {
        $this->WriteAttributeInteger('PairRoleTs', time());
        foreach ($kandidaten as $k) {
            if ($k['adresse'] === $this->host()) {
                $this->geraeteIdLernen((string)($k['txt']['deviceid'] ?? ''));   // Grundlage der Adress-Nachführung
            }
        }
        $gruppe = AirPlayGeraete::paarGruppe($kandidaten, $this->host(), $this->geraeteId());
        if (!$alle && $gruppe['andere'] === []) {
            return;   // gezielte Abfrage unvollständig: altes Ergebnis behalten, nächste volle Suche entscheidet
        }
        $daten = $gruppe['andere'] === [] ? [] : ['selbst' => $gruppe['selbst'], 'andere' => $gruppe['andere']];
        $this->WriteAttributeString('PairFound', (string)json_encode($daten));
        $this->SendDebug('Stereopaar', $daten === [] ? 'kein Paar gefunden' : (string)json_encode($daten, JSON_UNESCAPED_UNICODE), 0);
    }
}
