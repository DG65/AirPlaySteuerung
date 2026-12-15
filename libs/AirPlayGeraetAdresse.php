<?php

declare(strict_types=1);

require_once __DIR__ . '/AirPlayGeraete.php';

// ===========================================================================
// AirPlay-Gerät: Adresse nachführen (ab 0.14.0).
//
// HomePods holen sich ihre IP-Adresse per DHCP; bekommen sie eine neue, war die
// Instanz bis 0.13.3 still ausgefallen (live 14.12.2026: alle vier HomePods
// gleichzeitig umgezogen). Fest bleibt die Geräte-ID (Bonjour-TXT „deviceid“).
//
//  - Geräte-ID: Property DeviceID (vom Konfigurator) oder gelernt (Attribut
//    DeviceIdLearned) aus Netzsuche und Verbindungstest.
//  - Schlägt eine Verbindung fehl, sucht das Gerät über Symcons DNS-SD-Instanz
//    nach seiner Geräte-ID, höchstens alle ADRESS_SUCHABSTAND Sekunden.
//  - Die gefundene Adresse steht im Attribut HostFound {eingetragen, aktuell};
//    die Property Host gehört dem Nutzer und wird nie überschrieben. Ändert er
//    sie, gilt wieder seine Adresse.
// ===========================================================================

trait AirPlayGeraetAdresse
{
    /** Adresse, unter der das Gerät angesprochen wird: nachgeführt oder eingetragen. */
    private function host(): string
    {
        $eingetragen = trim($this->ReadPropertyString('Host'));
        $gefunden = $this->adresseGefunden();
        return $gefunden !== null && $gefunden['eingetragen'] === $eingetragen ? $gefunden['aktuell'] : $eingetragen;
    }

    /** @return array{eingetragen:string, aktuell:string}|null */
    private function adresseGefunden(): ?array
    {
        $g = json_decode($this->ReadAttributeString('HostFound'), true);
        return is_array($g) && is_string($g['eingetragen'] ?? null) && is_string($g['aktuell'] ?? null) && $g['aktuell'] !== '' ? $g : null;
    }

    /** Formularzeile: nur wenn das Gerät gerade unter einer anderen als der eingetragenen Adresse läuft. */
    private function adresseAnzeige(): string
    {
        $eingetragen = trim($this->ReadPropertyString('Host'));
        $aktuell = $this->host();
        return $aktuell !== $eingetragen
            ? AirPlayText::t('🔀 The device has a new address: now %s (entered: %s). Please enter the new address, or better give the device a fixed address in your router.', $aktuell, $eingetragen)
            : '';
    }

    private function geraeteId(): string
    {
        $id = strtoupper(trim($this->ReadPropertyString('DeviceID')));
        return $id !== '' ? $id : $this->ReadAttributeString('DeviceIdLearned');
    }

    /** Geräte-ID merken, wenn der Konfigurator keine eingetragen hat. */
    private function geraeteIdLernen(string $id): void
    {
        $id = strtoupper(trim($id));
        if ($id !== '' && trim($this->ReadPropertyString('DeviceID')) === '' && $this->ReadAttributeString('DeviceIdLearned') !== $id) {
            $this->WriteAttributeString('DeviceIdLearned', $id);
            $this->SendDebug('Adresse', 'Geräte-ID gelernt: ' . $id, 0);
        }
    }

    /**
     * Arbeit ausführen; scheitert schon der Verbindungsaufbau und findet die Netzsuche das Gerät unter
     * neuer Adresse, ein zweites Mal versuchen.
     */
    private function mitNachfuehrung(callable $arbeit): mixed
    {
        try {
            return $arbeit();
        } catch (AirPlayFehler $e) {
            if (!str_starts_with($e->vorlage, 'connection to ') || !$this->adresseNachfuehren()) {
                throw $e;
            }
            return $arbeit();
        }
    }

    /** Gerät per Geräte-ID im Netz suchen; true = unter neuer Adresse gefunden. */
    private function adresseNachfuehren(): bool
    {
        $id = $this->geraeteId();
        if ($id === '' || time() - $this->ReadAttributeInteger('HostCheckTs') < self::ADRESS_SUCHABSTAND) {
            return false;
        }
        $this->WriteAttributeInteger('HostCheckTs', time());
        $neu = AirPlayGeraete::adresseZu($this->netzKandidaten(), $id);
        $alt = $this->host();
        if ($neu === null || $neu === $alt) {
            $this->SendDebug('Adresse', $neu === null ? 'Gerät ' . $id . ' nicht in der Netzsuche' : 'Netzsuche nennt dieselbe Adresse ' . $neu, 0);
            return false;
        }
        $eingetragen = trim($this->ReadPropertyString('Host'));
        $this->WriteAttributeString('HostFound', (string)json_encode(['eingetragen' => $eingetragen, 'aktuell' => $neu]));
        $this->LogMessage(AirPlayText::t('Device no longer reachable at %s, found at %s — the module uses the new address. Please enter it or give the device a fixed address in your router.', $alt, $neu), KL_MESSAGE);
        $modell = $this->ReadPropertyString('Model');
        $this->SetSummary(trim($neu . ($modell !== '' ? ' · ' . $modell : '')));
        return true;
    }

    /**
     * Alle AirPlay-Geräte aus Symcons DNS-SD-Instanz; ohne DNS-SD leer.
     * @return list<array{txt:array<string,string>, name:string, adresse:string}>
     */
    private function netzKandidaten(?array $namen = null): array
    {
        $dnssd = IPS_GetInstanceListByModuleID(self::GUID_DNSSD);
        if ($dnssd === []) {
            return [];
        }
        $kandidaten = [];
        // $namen: nur diese Geräte gezielt abfragen (Paar-Rollen, ab 0.15.0), sonst alle AirPlay-Dienste
        $dienste = $namen !== null
            ? array_map(fn (string $n): array => ['Name' => $n, 'Type' => '_airplay._tcp', 'Domain' => 'local'], $namen)
            : @ZC_QueryServiceType($dnssd[0], '_airplay._tcp', '');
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
        return $kandidaten;
    }
}
