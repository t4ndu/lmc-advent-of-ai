**Lösung: MARZIPAN**

Jede Farbe eines Pixels ist eine Zahl von 0 bis 255. Das letzte Bit dieser Zahl ändert die Farbe um höchstens eine Stufe – unsichtbar. Im Blau-Kanal steht in genau diesem Bit die Botschaft:

```python
from PIL import Image
import numpy as np
bild = np.asarray(Image.open("winternacht.png"))
Image.fromarray((bild[:, :, 2] & 1) * 255).show()
```

**Learning:** Ein Chatbot, der das Bild nur „anschaut", sieht hier genauso wenig wie du. Mit Code-Ausführung kann er aber jedes einzelne Pixel nachrechnen. Die Frage „Was siehst du?" führt in die Sackgasse, die Bitte „Schreib ein Skript, das die einzelnen Farbkanäle und Bit-Ebenen sichtbar macht" zum Ziel. Dasselbe gilt für Diagramme und Scans: Wenn es genau werden muss, lass messen statt schauen.
