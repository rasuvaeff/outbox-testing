# Examples

| Script | Shows | Needs server? |
|---|---|---|
| `custom-storage.php` | every scenario against the core's `InMemoryStorage`, then against a storage whose `release()` is an upsert, with the violations it reports | no |

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 php examples/custom-storage.php
```
