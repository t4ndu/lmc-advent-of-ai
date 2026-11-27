**Lösung: SNOWFLAKE**

Nur die Zeile mit `NID_PACKET` 44 zählt. Ohne Header (`00 66`) und Füllbytes bleibt `53 4E 4F 57 46 4C 41 4B 45` – als ASCII gelesen: S-N-O-W-F-L-A-K-E. Die Pakete 4, 144 und 45 enthalten nur Ablenkungen (XMAS, SANTA, NOPE).

**Learning KI:** Rohdaten strukturiert untersuchen lassen – erst filtern, dann Header und Nutzlast trennen, dann dekodieren – und das Ergebnis Byte für Byte plausibilisieren.

**Learning ETCS:** Paket 44 gibt es wirklich. Es transportiert „Daten für Anwendungen außerhalb von ERTMS/ETCS", also zum Beispiel nationale Zusatzfunktionen, die das ETCS-System selbst nur durchreicht.
