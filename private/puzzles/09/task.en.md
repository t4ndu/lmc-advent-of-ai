Five sleighs, one day, a good 300 diagnostic messages. On exactly one sleigh the on-board power system really failed. The workshop knows the failure pattern:

- The four messages `K210`, `B115`, `G330` and `E404` occur **in exactly this order** on the same sleigh.
- **No more than 15 minutes** pass between the first and the last. Other messages may lie in between.
- Messages in the **first 10 minutes after "sleigh started"** (`S000`) do not count – that is just switch-on noise.

The file is in German. Its columns are time (`zeit`), sleigh (`schlitten`), `code`, `subsystem` and description (`beschreibung`) – you only need the first three.

**Which sleigh is affected, and when did the chain begin?** Enter the sleigh and the time of the first message, for example `S-01 08:15:00`.
