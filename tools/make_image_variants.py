#!/usr/bin/env python3
"""Offline generator for SHUT.UP product image variants.

Reads the product image paths currently stored in the database (read-only),
and writes resized copies next to the originals:

    storage/app/public/products/v720/<stem>.<jpg|png>
    storage/app/public/products/v1200/<stem>.<jpg|png>

Rules
  * Dry run by default. Nothing is written or deleted without --write.
  * Originals are never modified or deleted (their SHA-256 is checked before and after).
  * Writes are atomic. Each variant goes to a temp file (.tmp-*.part) in its own folder, is flushed,
    fsynced, set to mode 0644, decoded and checked (format, size, transparency), and only then
    published under its final name; a partial file never has a final name. Temp files are removed
    whatever happens. On POSIX the folder is fsynced afterwards (skipped where unsupported; on
    Windows it is not available, so after a power cut a new variant may be missing, never partial).
  * Publishing without --overwrite never replaces an existing file: it uses a hard link, which fails
    atomically if the name exists. If the filesystem has no hard links, Windows falls back to
    os.rename (which refuses to replace); anywhere else the run fails with a clear message rather
    than using a racy fallback. If another process publishes the same variant first and it is valid,
    that is reported as a skip.
  * Permissions: published files are 0644 (mkstemp would make them 0600, unreadable by a web server
    running as another user). Directory modes are never changed.
  * Existing variants are validated, not trusted. A valid one is skipped. A zero-byte, truncated,
    corrupt, wrong-size, wrong-format or wrong-transparency one is reported as INVALID and left
    untouched. --overwrite replaces it (atomically).
  * Stale variants of the other format (.jpg next to a .png, or the reverse) are reported as STALE
    on every run, never ignored because the preferred variant is valid, and removed only with
    --overwrite, after the new variant is published. If that removal fails it is reported as
    STALE-FAILED (the new variant stays; this is not a publishing failure).
  * Leftover temp files: those younger than one hour may belong to a run in progress and are kept.
    Older ones are removed by --write (reported by a dry run). Only regular files named
    .tmp-*.part directly inside v720/ and v1200/, never anything else, never recursively. A
    failure is reported (CLEANUP-FAILED) and the run continues.
  * products/v720 and products/v1200 must be real directories. If either is a symlink or junction
    (to anywhere) the run stops before writing or cleaning anything.
  * Exit status: 0 = everything valid or generated; 1 = a failure, an INVALID or STALE variant, or a
    failed cleanup; 2 = the run stopped before writing (bad path, collision, linked directory...).
  * Writes only inside products/v720/ and products/v1200/.
  * Opaque images become JPEG (quality 80, progressive, ICC profile kept). Images with real
    transparency become PNG with alpha.
  * Aspect ratio is kept, nothing is cropped, nothing is upscaled: a source narrower than the target
    is re-encoded at its own width. EXIF orientation is applied.
  * Two originals that would produce the same output name stop the run.

This is a developer tool. It needs Pillow and PHP on the machine that runs it;
neither is a runtime dependency of the Laravel app.

Usage (from the project root):
    python tools/make_image_variants.py            # dry run
    python tools/make_image_variants.py --write    # generate missing variants
    python tools/make_image_variants.py --write --overwrite   # also replace invalid (or all) variants
"""

from __future__ import annotations

import argparse
import errno
import hashlib
import io
import json
import os
import re
import subprocess
import sys
import tempfile
import time
from pathlib import Path

from PIL import Image, ImageOps

WIDTHS = (720, 1200)
JPEG_QUALITY = 80
PATH_RE = re.compile(r"^products/[^/\\]+\.(?:jpe?g|png|webp)$", re.IGNORECASE)

PHP_DUMP = (
    "require 'vendor/autoload.php';"
    "$app = require 'bootstrap/app.php';"
    "$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();"
    "echo \"\\n@@JSON@@\".json_encode(App\\Models\\Product::orderBy('id')->get(['id','handle','images'])"
    "->map(fn ($p) => ['handle' => $p->handle, 'images' => $p->images ?? []])->all());"
)


class VariantError(Exception):
    """A condition that must stop the run."""


class PublishUnsupported(Exception):
    """No safe atomic way to publish without replacing exists on this filesystem."""


def referenced_paths(project_root: Path) -> list[str]:
    """Image paths stored on products, in database order. Read-only."""
    env = {k: v for k, v in os.environ.items() if not k.startswith("DB_")}  # let .env decide
    try:
        out = subprocess.run(
            ["php", "-r", PHP_DUMP], cwd=project_root, env=env,
            capture_output=True, text=True, timeout=120, check=True,
        ).stdout
    except (OSError, subprocess.SubprocessError) as exc:
        raise VariantError(f"could not read product images from the database: {exc}") from exc
    if "@@JSON@@" not in out:
        raise VariantError("database query printed no JSON")
    products = json.loads(out.rsplit("@@JSON@@", 1)[1])
    paths: list[str] = []
    for product in products:
        for value in product["images"]:
            if value.startswith(("http://", "https://")):
                continue  # external URL, nothing local to resize
            paths.append(value)
    return paths


def sha256(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as fh:
        for chunk in iter(lambda: fh.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest()


def has_transparency(im: Image.Image) -> bool:
    if im.mode in ("RGBA", "LA"):
        return im.getchannel("A").getextrema()[0] < 255
    if im.mode == "PA":
        return True
    if im.mode == "P" and "transparency" in im.info:
        return im.convert("RGBA").getchannel("A").getextrema()[0] < 255
    return False


def encode(src: Path, width: int) -> tuple[bytes, str, tuple[int, int]]:
    """Return (bytes, extension, (w, h)) for one variant."""
    with Image.open(src) as im:
        im.load()
        im = ImageOps.exif_transpose(im)
        icc = im.info.get("icc_profile")
        alpha = has_transparency(im)
        target_w = min(width, im.width)  # never upscale
        target_h = max(1, round(im.height * target_w / im.width))
        if (target_w, target_h) != im.size:
            im = im.convert("RGBA" if alpha else "RGB") if im.mode not in ("RGB", "RGBA") else im
            im = im.resize((target_w, target_h), Image.LANCZOS)
        buf = io.BytesIO()
        if alpha:
            im = im.convert("RGBA")
            im.save(buf, "PNG", optimize=True, **({"icc_profile": icc} if icc else {}))
            return buf.getvalue(), "png", im.size
        im = im.convert("RGB")
        im.save(buf, "JPEG", quality=JPEG_QUALITY, optimize=True, progressive=True,
                **({"icc_profile": icc} if icc else {}))
        return buf.getvalue(), "jpg", im.size


def plan(paths: list[str], products_dir: Path) -> list[dict]:
    """Validate every path and detect collisions before anything is written."""
    seen_stems: dict[str, str] = {}
    items = []
    for value in dict.fromkeys(paths):  # the same file referenced twice is processed once
        if not PATH_RE.match(value) or ".." in value:
            raise VariantError(f"unexpected image path in database: {value!r}")
        src = products_dir / Path(value).name
        if not src.is_file():
            raise VariantError(f"referenced original is missing: {value}")
        stem = src.stem
        if stem in seen_stems:
            raise VariantError(f"name collision: {value} and {seen_stems[stem]} share the stem {stem!r}")
        seen_stems[stem] = value
        items.append({"value": value, "src": src, "stem": stem})
    return items


TEMP_PREFIX = ".tmp-"
TEMP_SUFFIX = ".part"
# Temp files younger than this may belong to a generator that is running right now and are never
# removed. Older ones are leftovers of an interrupted run (cleaned by --write).
TEMP_MAX_AGE_SECONDS = 3600
# Mode of every published variant. tempfile.mkstemp() creates files 0600, which a web server running
# as another user could not read; public images are explicitly 0644, whatever the umask. Directory
# modes are never changed by this tool. (On Windows only the read-only flag is affected.)
PUBLIC_FILE_MODE = 0o644
FORMATS = {"jpg": "JPEG", "png": "PNG"}


def source_facts(src: Path) -> tuple[int, int, bool]:
    """(width, height, has_transparency) of an original, after EXIF orientation."""
    with Image.open(src) as im:
        im.load()
        im = ImageOps.exif_transpose(im)
        return im.width, im.height, has_transparency(im)


def expected_spec(facts: tuple[int, int, bool], width: int) -> tuple[str, tuple[int, int]]:
    """The extension and size a variant of this width must have. Mirrors encode(): no upscaling."""
    sw, sh, alpha = facts
    target_w = min(width, sw)
    return ("png" if alpha else "jpg"), (target_w, max(1, round(sh * target_w / sw)))


def check_image(source, ext: str, expected_size: tuple[int, int]) -> str | None:
    """Why this image is not the variant we expect, or None if it is valid.

    `source` is a path or a file-like object. The image is fully decoded, so a truncated or
    corrupt file is caught, not just one with a readable header.
    """
    try:
        if isinstance(source, Path):
            if source.stat().st_size == 0:
                return "zero-byte file"
        with Image.open(source) as im:
            fmt, size, mode = im.format, im.size, im.mode
            im.load()
    except Exception as exc:
        return f"cannot be decoded (corrupt or truncated): {exc}"
    if fmt != FORMATS[ext]:
        return f"format is {fmt}, expected {FORMATS[ext]}"
    if size != expected_size:
        return f"size is {size[0]}x{size[1]}, expected {expected_size[0]}x{expected_size[1]}"
    if ext == "png" and mode not in ("RGBA", "LA", "PA"):
        return f"expected a PNG with transparency, found mode {mode}"
    if ext == "jpg" and mode not in ("RGB", "L"):
        return f"expected an opaque JPEG, found mode {mode}"
    return None


def publish(tmp: Path, dest: Path, overwrite: bool) -> None:
    """Move a validated temp file to its final name in one atomic step.

    * `overwrite`: os.replace(), atomic. If it fails, the old destination is untouched.
    * Otherwise the destination must never be replaced, so a no-clobber operation is needed:
        - a hard link (link(2) / CreateHardLink) fails if the name exists, atomically;
        - if the filesystem genuinely has no hard links (see link_unsupported()), Windows can
          still use os.rename(), which refuses to replace an existing file;
        - anywhere else (POSIX rename() silently replaces) there is no safe atomic no-clobber
          operation in the standard library, so this raises PublishUnsupported instead of using
          a check-then-replace or copy fallback, which would be racy.
      Any other error from the link, such as a permission error, is raised as it is.

    Raises FileExistsError when the destination already exists and `overwrite` is false.
    """
    if overwrite:
        os.replace(tmp, dest)
        return
    try:
        os.link(tmp, dest)
    except FileExistsError:
        raise
    except OSError as exc:
        if not link_unsupported(exc):
            raise
        if not rename_refuses_to_replace():
            raise PublishUnsupported(
                f"this filesystem does not support hard links, so a new variant cannot be published "
                f"without risking replacing a file another process just created ({exc}). Run on a "
                f"filesystem with hard-link support, or pass --overwrite to replace atomically."
            ) from exc
        os.rename(tmp, dest)  # Windows: raises FileExistsError if dest exists
        return
    tmp.unlink()


def link_unsupported(exc: OSError) -> bool:
    """True only for errors that mean "this filesystem cannot make hard links".

    Not for permission errors, a full disk or anything else: those must not trigger a fallback.
    EPERM is what Linux reports for filesystems without links (FAT, some network and FUSE mounts);
    our own freshly created temp file cannot trip the protected_hardlinks restriction.
    """
    unsupported = {getattr(errno, name) for name in ("EPERM", "ENOTSUP", "EOPNOTSUPP", "ENOSYS")
                   if hasattr(errno, name)}
    # Windows: ERROR_INVALID_FUNCTION (1) and ERROR_NOT_SUPPORTED (50) on FAT/exFAT and some shares.
    return getattr(exc, "winerror", None) in (1, 50) or exc.errno in unsupported


def rename_refuses_to_replace() -> bool:
    """os.rename() refuses to replace an existing file on Windows; on POSIX it silently replaces."""
    return os.name == "nt"


def fsync_directory(directory: Path) -> bool:
    """Flush a directory entry to disk so a just-published rename survives a power cut.

    POSIX only. Windows cannot open a directory with os.open(), and some POSIX filesystems
    reject fsync on a directory; both are ignored, because the file itself is already complete
    and fsynced. Without this, after a power loss a new variant may be missing (never partial).
    Returns whether the directory was synced.
    """
    if not hasattr(os, "O_DIRECTORY"):
        return False
    try:
        fd = os.open(directory, os.O_RDONLY | os.O_DIRECTORY)
    except OSError:
        return False
    try:
        os.fsync(fd)
        return True
    except OSError:
        return False
    finally:
        os.close(fd)


def write_atomically(data: bytes, dest: Path, ext: str, expected_size: tuple[int, int], overwrite: bool) -> None:
    """Write `data` to `dest` so that a partial file never has the final name.

    The bytes go to a temp file in the same directory, are flushed and fsynced, given the public
    file mode, decoded and checked, and only then published. The temp file is removed whatever
    happens. Raises FileExistsError if another process published `dest` first (no overwrite).
    """
    fd, name = tempfile.mkstemp(prefix=TEMP_PREFIX, suffix=TEMP_SUFFIX, dir=dest.parent)
    tmp = Path(name)
    try:
        with os.fdopen(fd, "wb") as fh:
            fh.write(data)
            fh.flush()
            os.fsync(fh.fileno())
        # mkstemp creates the file 0600, which would make the published variant unreadable by a
        # web server running as another user. Public images get an explicit, umask-independent mode.
        os.chmod(tmp, PUBLIC_FILE_MODE)
        problem = check_image(tmp, ext, expected_size)
        if problem:
            raise VariantError(f"generated file failed validation: {problem}")
        publish(tmp, dest, overwrite)
        fsync_directory(dest.parent)
    finally:
        if tmp.exists():
            tmp.unlink()


def is_link(path: Path) -> bool:
    """A symlink, or a Windows junction (Path.is_junction needs Python 3.12)."""
    return path.is_symlink() or getattr(path, "is_junction", lambda: False)()


def check_variant_dir(products_dir: Path, width: int) -> Path:
    """The variant directory for a width, refusing one that is a link or resolves anywhere else.

    products/v<width> must really be a directory directly inside products/. If it is a symlink
    or junction (to anywhere, inside or outside), or its real path differs, nothing is written
    to it and nothing in it is cleaned up. A folder that does not exist yet is fine.
    """
    path = products_dir / f"v{width}"
    if not path.exists() and not is_link(path):
        return path
    expected = os.path.normcase(os.path.join(os.path.realpath(products_dir), f"v{width}"))
    if is_link(path) or os.path.normcase(os.path.realpath(path)) != expected:
        raise VariantError(
            f"{path} is a symlink/junction or resolves outside products/ "
            f"({os.path.realpath(path)}); refusing to write to or clean it"
        )
    return path


def leftover_temp_files(dirs) -> list[Path]:
    """Regular `.tmp-*.part` files directly inside the variant directories. Never recursive."""
    found = []
    for d in dirs:
        if not d.is_dir():
            continue
        for p in d.glob(f"{TEMP_PREFIX}*{TEMP_SUFFIX}"):
            if p.is_file() and not p.is_symlink():
                found.append(p)
    return sorted(found)


def clean_leftovers(dirs, write: bool, stats: dict, out, now: float | None = None) -> None:
    """Report, and with --write remove, temp files left by an interrupted run.

    A temp file younger than TEMP_MAX_AGE_SECONDS may belong to a generator that is running right
    now, so it is kept. Failure to remove one is reported and counted, and the run continues.
    """
    now = time.time() if now is None else now
    for tmp in leftover_temp_files(dirs):
        where = f"{tmp.parent.name}/{tmp.name}"
        try:
            age = now - tmp.stat().st_mtime
        except OSError as exc:
            stats["cleanup_failed"] += 1
            out(f"  CLEANUP-FAILED {where}: cannot inspect it: {exc}")
            continue
        if age < TEMP_MAX_AGE_SECONDS:
            out(f"  NOTE    {where}: recent temp file kept (it may belong to a run in progress)")
            continue
        if not write:
            out(f"  NOTE    {where}: leftover from an interrupted run, {age / 3600:.1f} h old (removed by --write)")
            continue
        try:
            tmp.unlink()
        except FileNotFoundError:
            out(f"  NOTE    {where}: already removed by another process")
        except OSError as exc:  # PermissionError (file in use on Windows) and anything else
            stats["cleanup_failed"] += 1
            out(f"  CLEANUP-FAILED {where}: {exc}")
        else:
            out(f"  CLEANED {where}: leftover from an interrupted run, {age / 3600:.1f} h old")


def run(project_root: Path, write: bool, overwrite: bool, paths: list[str] | None = None,
        out=print) -> int:
    products_dir = project_root / "storage" / "app" / "public" / "products"
    paths = referenced_paths(project_root) if paths is None else paths
    items = plan(paths, products_dir)
    # Refuse linked variant directories before anything is written or cleaned.
    variant_dirs = {w: check_variant_dir(products_dir, w) for w in WIDTHS}
    out(f"{'WRITE' if write else 'DRY RUN'}{' (overwrite)' if overwrite else ''}: "
        f"{len(items)} referenced originals, widths {WIDTHS}")

    before = {i["src"]: sha256(i["src"]) for i in items}
    stats = {"generated": 0, "replaced": 0, "would_generate": 0, "would_replace": 0,
             "skipped": 0, "invalid": 0, "stale": 0, "stale_failed": 0, "cleanup_failed": 0, "failed": 0}
    tot_src = tot_out = 0

    # A variant name must not collide with an original (a file sitting in products/).
    for item in items:
        for ext in ("jpg", "png"):
            clash = products_dir / f"{item['stem']}.{ext}"
            if clash.exists() and clash != item["src"]:
                raise VariantError(f"variant name {item['stem']}.{ext} collides with another file in products/")

    clean_leftovers(variant_dirs.values(), write, stats, out)

    for item in items:
        src = item["src"]
        try:
            facts = source_facts(src)
        except Exception as exc:  # unreadable original: report it, keep going
            stats["failed"] += 1
            out(f"  FAILED  {item['stem']}: cannot read original: {exc}")
            continue
        sw, sh, _ = facts
        for w in WIDTHS:
            dest_dir = variant_dirs[w]
            ext, expected = expected_spec(facts, w)
            other_ext = "png" if ext == "jpg" else "jpg"
            dest = dest_dir / f"{item['stem']}.{ext}"
            stale = dest_dir / f"{item['stem']}.{other_ext}"
            label = f"{item['stem']} v{w}"
            stale_present = stale.exists() or stale.is_symlink()

            # What is already there? A valid variant is skipped; anything else is reported.
            problem = None
            if dest.is_symlink():
                problem = "is a symbolic link, not a regular file"
            elif dest.exists():
                problem = check_image(dest, ext, expected)
                if problem is None and not overwrite:
                    stats["skipped"] += 1
                    out(f"  SKIP    {label}: valid ({expected[0]}x{expected[1]} {ext})")
                    if stale_present:
                        # The preferred variant being valid does not make the leftover harmless:
                        # the application tries .jpg before .png, so a stale .jpg can shadow a good .png.
                        stats["stale"] += 1
                        out(f"  STALE   {label}: an unused .{other_ext} variant remains next to the valid "
                            f".{ext}. Not removed; rerun with --overwrite to remove it.")
                    continue
            elif stale_present:
                problem = f"a .{other_ext} variant exists but this original needs a .{ext} one (wrong format)"
            if problem and not overwrite:
                stats["invalid"] += 1
                out(f"  INVALID {label}: {problem}. Left untouched; rerun with --overwrite to replace it.")
                continue

            replacing = dest.exists() or stale_present
            try:
                data, out_ext, (ow, oh) = encode(src, w)
                problem_new = check_image(io.BytesIO(data), out_ext, expected)
                if out_ext != ext or problem_new:
                    raise VariantError(f"generated image failed validation: {problem_new or 'unexpected format'}")
            except Exception as exc:  # one bad file must not hide the rest
                stats["failed"] += 1
                out(f"  FAILED  {label}: {exc}")
                continue
            line = (f"{label}: {sw}x{sh} {src.stat().st_size:,} B -> {ow}x{oh} {len(data):,} B {ext}"
                    + (f" (was invalid: {problem})" if problem else ""))

            if not write:
                stats["would_replace" if replacing else "would_generate"] += 1
                tot_src += src.stat().st_size
                tot_out += len(data)
                out(f"  {'WOULD REPLACE' if replacing else 'WOULD   '} {line}")
                if overwrite and stale_present:
                    out(f"  WOULD REMOVE {label}: stale .{other_ext} variant")
                continue

            dest_dir.mkdir(parents=True, exist_ok=True)
            check_variant_dir(products_dir, w)  # still a real directory? (it may have been created just now)
            try:
                write_atomically(data, dest, ext, expected, overwrite)
            except FileExistsError:
                # Another process published this variant between our check and our publish.
                # Its file is never replaced; if it is valid this is simply a skip.
                late = check_image(dest, ext, expected)
                if late is None:
                    stats["skipped"] += 1
                    out(f"  SKIP    {label}: another process published a valid variant first")
                else:
                    stats["invalid"] += 1
                    out(f"  INVALID {label}: another process published this variant first and it is {late}. "
                        f"Left untouched; rerun with --overwrite to replace it.")
                continue
            except Exception as exc:
                stats["failed"] += 1
                out(f"  FAILED  {line}: {exc}")
                continue
            stats["replaced" if replacing else "generated"] += 1
            tot_src += src.stat().st_size
            tot_out += len(data)
            out(f"  {'REPLACED' if replacing else 'WROTE   '} {line}")

            # Only now, with the new variant published and valid, remove a variant of the other
            # format (it would shadow the new one). A failure here is not a publishing failure:
            # the good variant stays, and the leftover is reported on this and every later run.
            if overwrite and stale_present:
                try:
                    stale.unlink()
                    fsync_directory(dest_dir)
                    out(f"  REMOVED {label}: stale .{other_ext} variant")
                except OSError as exc:
                    stats["stale_failed"] += 1
                    out(f"  STALE-FAILED {label}: the new .{ext} variant is published, but the stale "
                        f".{other_ext} variant could not be removed: {exc}")

    after = {i["src"]: sha256(i["src"]) for i in items}
    if before != after:
        raise VariantError("an original changed during the run - investigate immediately")
    out(f"summary: {stats}; originals unchanged (SHA-256 verified); "
        f"source bytes for processed pairs {tot_src:,} -> output {tot_out:,}")
    if stats["invalid"]:
        out(f"{stats['invalid']} existing variant(s) are invalid and were NOT changed; see INVALID lines above.")
    if stats["stale"] or stats["stale_failed"]:
        out("stale alternate-format variant(s) remain; see STALE lines above (the application may prefer them).")
    if stats["cleanup_failed"]:
        out(f"{stats['cleanup_failed']} leftover temp file(s) could not be removed; see CLEANUP-FAILED lines above.")
    failing = ("failed", "invalid", "stale", "stale_failed", "cleanup_failed")
    return 1 if any(stats[k] for k in failing) else 0


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    ap.add_argument("--write", action="store_true", help="actually write files (default: dry run)")
    ap.add_argument("--overwrite", action="store_true", help="replace variants that already exist")
    ap.add_argument("--project-root", type=Path, default=Path(__file__).resolve().parent.parent)
    args = ap.parse_args(argv)
    try:
        return run(args.project_root.resolve(), args.write, args.overwrite)
    except VariantError as exc:
        print(f"STOPPED: {exc}", file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
