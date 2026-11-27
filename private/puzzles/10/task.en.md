An elf has "encrypted" his favourite biscuit – with a script he no longer understands himself. Naturally there are no comments.

```python
def wichtel(s):
    r = []
    for i, c in enumerate(s[::-1]):
        r.append(((ord(c) * 3) ^ 42) + 7 * (i % 3))
    r.insert(2, -1)
    r.insert(7, -1)
    return r

print(wichtel(GEBAECK))
# [192, 227, -1, 243, 214, 218, 228, -1, 205, 248, 306]
```

**Which word was in `GEBAECK`?**

`GEBAECK` is German for biscuit, and the word you are looking for is German too.
