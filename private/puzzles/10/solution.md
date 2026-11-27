**Lösung: ZIMTSTERN**

Das Skript dreht das Wort um, rechnet jeden Buchstaben um (Zeichencode mal 3, XOR 42, plus 0, 7 oder 14 je nach Position) und schiebt zwei `-1` als Störwerte ein. Die Umkehrung:

```python
def zurueck(q):
    q = [w for w in q if w >= 0]
    return "".join(chr(((w - 7 * (i % 3)) ^ 42) // 3) for i, w in enumerate(q))[::-1]
```

**Learning:** Fremden oder alten Code zu verstehen ist eine Paradedisziplin von Sprachmodellen. Bewährt hat sich die Reihenfolge: erst erklären lassen, dann die Umkehrung schreiben lassen, dann ausführen und mit dem bekannten Ergebnis vergleichen. Rechnet die KI nur „im Kopf", verrutscht bei XOR und Indizes gern etwas. Der Probelauf ist deine Kontrolle.
