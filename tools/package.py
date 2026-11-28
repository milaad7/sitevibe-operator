"""Build reproducible install and developer archives from tracked project areas."""
import re
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
DIST = ROOT / "dist"

VERSION = re.search(r"^ \* Version: ([\d.]+)$", (ROOT / "sitevibe/sitevibe.php").read_text(encoding="utf-8"), re.M)[1]


def files_under(directory, suffixes):
    return sorted(p for p in (ROOT / directory).rglob("*")
                  if p.is_file() and p.suffix in suffixes and "__pycache__" not in p.parts)


def package(name, files):
    archive = DIST / f"{name}-{VERSION}.zip"
    with ZipFile(archive, "w", compression=ZIP_DEFLATED) as output:
        for source in files:
            info = ZipInfo(source.relative_to(ROOT).as_posix(), date_time=(2026, 1, 1, 0, 0, 0))
            info.compress_type = ZIP_DEFLATED
            info.external_attr = 0o100644 << 16
            output.writestr(info, source.read_bytes())
    with ZipFile(archive) as check:
        assert check.testzip() is None and len(check.namelist()) == len(files)
    print(archive)


if __name__ == "__main__":
    DIST.mkdir(exist_ok=True)
    plugin = files_under("sitevibe", {".php", ".md", ".txt", ".po", ".mo", ".pot"})
    package("sitevibe", plugin)
    package("sitevibe-source", plugin + files_under("tests", {".php", ".json", ".py", ".mjs"})
            + [Path(__file__).resolve()] + [ROOT / name for name in
               ("README.md", "LICENSE", "SECURITY.md", "PUBLISH.fa.md", ".gitignore", ".github/workflows/check.yml")])

