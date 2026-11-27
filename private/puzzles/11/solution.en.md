**Answer: MARZIPAN**

Each colour of a pixel is a number from 0 to 255. The last bit of that number changes the colour by one level at most – invisible. In the blue channel, exactly this bit holds the message:

```python
from PIL import Image
import numpy as np
bild = np.asarray(Image.open("winternacht.png"))
Image.fromarray((bild[:, :, 2] & 1) * 255).show()
```

**Learning:** A chatbot that merely "looks at" the picture sees as little here as you do. With code execution, however, it can check every single pixel. The question "What do you see?" leads to a dead end; the request "Write a script that makes the individual colour channels and bit planes visible" leads to the goal. The same goes for charts and scans: when it has to be exact, have it measured rather than looked at.
