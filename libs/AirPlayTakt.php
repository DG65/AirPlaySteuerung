<?php

declare(strict_types=1);

// ===========================================================================
// Sendetakt des Audiostroms (ab 0.13.3), ohne Netz und Uhr prüfbar.
//
// Ein Paket trägt 352 Frames, also knapp 8 ms Ton. Windows weckt ein wartendes
// Programm aber standardmäßig nur etwa alle 15,6 ms; dort ging bis 0.13.2 jedes
// zweite Paket „zu spät“ raus (Forum #20, 202 von gut 400), hörbar war nichts.
// Deshalb:
//  - Vorlauf: ein Paket darf bis zu VORLAUF Sekunden vor seiner Zeit gehen.
//    Der Empfänger ordnet nach RTP-Zeit, nicht nach Ankunft; ein grober Takt
//    schickt dann einfach zwei Pakete hintereinander.
//  - Verspätet zählt nur, was mehr als TOLERANZ hinter seiner Zeit liegt. Der
//    HomePod puffert 1,5 s (LATENZ); erst ab einer halben Sekunde Rückstand
//    wird es eng.
// ===========================================================================

final class AirPlayTakt
{
    public const VORLAUF = 0.05;
    public const TOLERANZ = 0.5;

    public function __construct(private readonly float $intervall)
    {
    }

    /** Sollzeit (Sekunden ab Start), zu der Paket $i gehen sollte. */
    public function soll(int $i): float
    {
        return $i * $this->intervall;
    }

    /** Wie lange vor Paket $i noch zu warten ist (0 = sofort senden). */
    public function wartezeit(int $i, float $vergangen): float
    {
        return max(0.0, $this->soll($i) - self::VORLAUF - $vergangen);
    }

    /** Ging Paket $i zum Zeitpunkt $vergangen so spät, dass der Puffer leidet? */
    public function verspaetet(int $i, float $vergangen): bool
    {
        return $vergangen - $this->soll($i) > self::TOLERANZ;
    }
}
