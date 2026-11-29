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
                fn (array $m): string => $m['name'] . ' (' . $m['adresse'] . ')',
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
        if (time() - $this->ReadAttributeInteger('PairCheckTs') >= self::PAAR_SUCHABSTAND) {
            $this->paarSuchen();
        }
        return array_column($this->paarGefunden(), 'adresse');
    }

    /** @return list<string> */
    private function paarHandAdressen(): array
    {
        $teile = preg_split('/[\s,;]+/', trim($this->ReadPropertyString('PairMembers'))) ?: [];
        return array_values(array_unique(array_filter($teile, fn (string $a): bool => $a !== '' && $a !== $this->host())));
    }

    /** @return list<array{name:string, adresse:string}> */
    private function paarGefunden(): array
    {
        $liste = json_decode($this->ReadAttributeString('PairFound'), true);
        return is_array($liste) ? array_values(array_filter($liste, fn ($m): bool => is_array($m) && isset($m['adresse'], $m['name']))) : [];
    }

    /** Netzsuche nach den übrigen Lautsprechern; Ergebnis ins Attribut PairFound. Ohne DNS-SD: leer. */
    private function paarSuchen(): void
    {
        $this->WriteAttributeInteger('PairCheckTs', time());
        $dnssd = IPS_GetInstanceListByModuleID(self::GUID_DNSSD);
        if ($dnssd === [] || $this->host() === '') {
            $this->WriteAttributeString('PairFound', '[]');
            return;
        }
        $kandidaten = [];
        $dienste = @ZC_QueryServiceType($dnssd[0], '_airplay._tcp', '');
        foreach (is_array($dienste) ? $dienste : [] as $d) {
            $antwort = @ZC_QueryService($dnssd[0], (string)$d['Name'], (string)($d['Type'] ?? '_airplay._tcp'), (string)($d['Domain'] ?? 'local'));
            $a = is_array($antwort) && isset($antwort[0]) ? $antwort[0] : null;
            if ($a === null) {
                continue;
            }
            $kandidaten[] = [
                'txt' => AirPlayGeraete::txt((array)($a['TXTRecords'] ?? [])),
                'name' => (string)preg_replace('/\._airplay\._tcp.*$/', '', (string)$d['Name']),
                'adresse' => (string)($a['IPv4'][0] ?? rtrim((string)($a['Host'] ?? ''), '.')),
            ];
        }
        $geraeteId = strtoupper(trim($this->ReadPropertyString('DeviceID')));
        $haupt = null;
        foreach ($kandidaten as $k) {
            if ($k['adresse'] === $this->host() || ($geraeteId !== '' && strtoupper((string)($k['txt']['deviceid'] ?? '')) === $geraeteId)) {
                $haupt = $k['txt'];
                break;
            }
        }
        $mitglieder = $haupt === null ? [] : AirPlayGeraete::paarMitglieder($haupt, $kandidaten);
        $this->WriteAttributeString('PairFound', (string)json_encode($mitglieder));
        $this->SendDebug('Stereopaar', $mitglieder === [] ? 'kein Paar gefunden' : (string)json_encode($mitglieder, JSON_UNESCAPED_UNICODE), 0);
    }
}
