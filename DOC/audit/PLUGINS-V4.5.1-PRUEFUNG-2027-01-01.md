# Prüfung der öffentlichen Plugins mit 365CMS 4.5.1

Stand: 2027-01-01. Geprüft auf zwei Testinstallationen mit PHP 8.4 und MariaDB: 365CMS 4.5.1 (Theme cms-phinit, dazu stichprobenartig cms-default und business) und 365CMS 4.4.6 (Theme cms-showcase).

## Ergebnis

Alle sechs Plugins laufen mit 365CMS 4.5.1 ohne PHP-Fehler und ohne Fehler in der Browserkonsole. Mindestversion bleibt 365CMS 4.0.0; neuere Schnittstellen werden nur genutzt, wenn der Core sie anbietet.

| Plugin | bisher | neu |
|---|---|---|
| cms-booking | 4.2.7 | 4.2.8 |
| cms-beratung | 3.2.6 | 3.2.7 |
| cms-promos | 4.2.6 | 4.2.7 |
| cms-projects | 4.1.6 | 4.1.7 |
| 365NET-eventsandspeaker | 4.2.8 | 4.3.0 |
| 365NET-expertsandcompanie | 2.2.7 | 2.3.0 |

## Umfang

- Aktivierung samt Sicherheitsprüfung des Cores auf beiden Versionen.
- Rund 90 Adminseiten je Version im Browser: Statuscode, PHP-Protokoll, Konsole, mobile Breite.
- Alle Einstellungsseiten: jedes Feld geändert, gespeichert, neu gelesen, Ausgangswerte wiederhergestellt.
- Anlegen und Löschen über die Oberfläche: Anbieter, Leistung, Promo, Projekt, Board, Widget, Ticket (auch Verschieben per Ziehen), Event, Speaker, Expert, Company.
- Öffentliche Abläufe: Termin buchen auf Deutsch und Englisch, Beratungsanfrage absenden.
- Öffentliche Seiten auf Deutsch und Englisch: Überschriften, Beschreibung, Canonical, `hreflang`, Beschriftungen, mobile Breite; fehlende Einträge liefern 404.
- Mitgliederbereich (Projekte, Buchungen), Seitensuche, Sitemap, Link-Prüfung mit vorhandenen und fehlenden Zielen.

## Befunde und Korrekturen

| Nr. | Plugin | Befund | Korrektur |
|---|---|---|---|
| 1 | alle | Die neue Link-Prüfung des Cores kannte die Adressen der Plugins nicht | Filter `cms_link_is_reachable` beantwortet sie mit Begründung |
| 2 | alle | Breite Tabellen verbreiterten auf dem Smartphone die ganze Adminseite | Tabellen scrollen in ihrem Rahmen |
| 3 | Events, Experts | Englische Seiten hatten eine deutsche Oberfläche, Links führten zurück auf deutsche Seiten | Englische Oberfläche, Links und Suchtreffer bleiben in der Sprache |
| 4 | Booking, Promos, Projects | Kein `hreflang` für die deutsche und englische Fassung | wird ab 365CMS 4.4.0 ausgegeben |
| 5 | Booking, Promos | Canonical enthielt bei Installation im Unterverzeichnis den Pfad doppelt | korrigiert |
| 6 | Beratung | Technische englische Feldnamen, Farbfelder als Strich, gequetschte Häkchentexte, unlesbarer Löschknopf | korrigiert |
| 7 | Beratung, Projects | Mehrere Hauptüberschriften auf einer Seite | je Seite genau eine |
| 8 | Projects | Mitgelieferte Überschrift auf englischen Seiten deutsch | übersetzt, eigene Texte unverändert |
| 9 | Experts | Suchfelder der gemeinsamen Übersicht ungestaltet, Codes statt Texte | korrigiert |

## Hinweise und offene Punkte

- Inhalte von Events, Speakern, Experts und Companies sind nur einmal gepflegt. Ihre englischen Seiten verweisen deshalb weiter per Canonical auf die deutsche Fassung und tragen kein `hreflang`.
- Das Theme cms-phinit baut den Seitenkopf selbst auf und übernimmt Titelzusätze, Beschreibung und `hreflang` von Plugins nicht. Das betrifft das Theme, nicht die Plugins; mit den übrigen geprüften Themes stimmen die Angaben.
- Mailversand und Webhook wurden nur bis zur Übergabe an den Core geprüft, nicht mit einem echten Empfänger.
