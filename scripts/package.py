#!/usr/bin/env python3
"""Build a deterministic, runtime-only WordPress installation archive."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED
root = Path(__file__).resolve().parents[1]
destination = root / 'dist' / 'related-links-inside-content-2.0.0.zip'
files = [root / name for name in ['rlic.php', 'readme.txt', 'LICENSE']]
files += sorted((root / 'includes').rglob('*.php'))
files += sorted(path for path in (root / 'assets').rglob('*') if path.is_file())
destination.parent.mkdir(exist_ok=True)
with ZipFile(destination, 'w', ZIP_DEFLATED) as archive:
    for path in files:
        entry = ZipInfo('related-links-inside-content/' + path.relative_to(root).as_posix(), (2026, 12, 29, 0, 0, 0))
        entry.compress_type = ZIP_DEFLATED
        entry.external_attr = 0o100644 << 16
        archive.writestr(entry, path.read_bytes())
print(destination)
