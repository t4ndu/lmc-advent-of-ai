Ein Wichtel aus der Testabteilung hat eine Adventsbotschaft in einem Telegramm-Mitschnitt versteckt. Der Auszug unten ist **rein synthetisch** und stark vereinfacht – er sieht nur so ähnlich aus wie ein Analyse-Export.

Aufbau jeder Nutzlast: 2 Byte Header, danach die Daten, aufgefüllt mit `00`.

```
ZEIT     NID_PACKET  LEN  NUTZLAST (HEX)
T+0.000  5           12   00 1F A4 03 7C 00 00 2B 10 FF 00 01
T+0.350  4           8    00 01 58 4D 41 53 00 00
T+0.900  21          10   0A 14 1E 28 32 3C 46 50 5A 64
T+1.240  144         8    00 01 53 41 4E 54 41 00
T+1.800  27          12   00 03 11 0C 7F 7F 00 20 04 00 00 00
T+2.150  44          14   00 66 53 4E 4F 57 46 4C 41 4B 45 00 00 00
T+2.700  45          8    00 01 4E 4F 50 45 00 00
T+3.100  5           12   00 1F A4 03 7D 00 00 2B 10 FF 00 01
```

Die Botschaft steckt als Text **ausschließlich in Paket 44**.

**Welches Wort wurde übertragen?**
