"""Build the installable zip with only the files WordPress needs.

Run:  python tools/build-zip.py      ->  ../catalog-checkup-<version>.zip
"""
import os
import re
import zipfile

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SHIP = ['catalog-checkup.php', 'uninstall.php', 'readme.txt', 'LICENSE', 'assets', 'includes', 'languages']

version = re.search(r"define\( 'CCU_VERSION', '([^']+)' \)", open(os.path.join(ROOT, 'catalog-checkup.php'), encoding='utf-8').read()).group(1)
out = os.path.join(os.path.dirname(ROOT), 'catalog-checkup-%s.zip' % version)
n = 0
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for item in SHIP:
        path = os.path.join(ROOT, item)
        files = [path] if os.path.isfile(path) else [os.path.join(d, f) for d, _, fs in os.walk(path) for f in sorted(fs)]
        for f in sorted(files):
            z.write(f, 'catalog-checkup/' + os.path.relpath(f, ROOT).replace(os.sep, '/'))
            n += 1
print(out, n, 'files')
