"""Tests for make_image_variants.py. They use synthetic images in a temp folder only.

Run from the project root:  python -m unittest tools.test_make_image_variants -v
(or:  python tools/test_make_image_variants.py)
"""

import errno
import io
import os
import subprocess
import sys
import tempfile
import threading
import time
import unittest
from pathlib import Path
from unittest import mock

sys.path.insert(0, str(Path(__file__).resolve().parent))

from PIL import Image  # noqa: E402

import make_image_variants as mv  # noqa: E402


def backdate(path, hours):
    """Make a file look `hours` old."""
    then = time.time() - hours * 3600
    os.utime(path, (then, then))


def link_dir(link, target):
    """Make `link` a directory symlink, or on Windows a junction (no privilege needed).
    Returns False if neither can be created here."""
    try:
        os.symlink(target, link, target_is_directory=True)
        return True
    except (OSError, NotImplementedError):
        pass
    if os.name == "nt":
        result = subprocess.run(["cmd", "/c", "mklink", "/J", str(link), str(target)], capture_output=True)
        return result.returncode == 0
    return False


class VariantTest(unittest.TestCase):
    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.root = Path(self._tmp.name)
        self.products = self.root / "storage" / "app" / "public" / "products"
        self.products.mkdir(parents=True)
        self.log = []

    def tearDown(self):
        self._tmp.cleanup()

    def make(self, name, size=(2000, 2500), mode="RGB", color=(200, 30, 30), fmt=None, **save):
        p = self.products / name
        Image.new(mode, size, color).save(p, fmt, **save)
        return p

    def go(self, paths, write=False, overwrite=False):
        return mv.run(self.root, write, overwrite, paths=paths, out=self.log.append)

    def test_dry_run_writes_nothing(self):
        self.make("a.jpg")
        self.assertEqual(self.go(["products/a.jpg"]), 0)
        self.assertFalse((self.products / "v720").exists())
        self.assertFalse((self.products / "v1200").exists())

    def test_write_makes_resized_jpegs_with_aspect_ratio(self):
        self.make("a.jpg")
        self.go(["products/a.jpg"], write=True)
        with Image.open(self.products / "v720" / "a.jpg") as im:
            self.assertEqual(im.size, (720, 900))
            self.assertEqual(im.format, "JPEG")
        with Image.open(self.products / "v1200" / "a.jpg") as im:
            self.assertEqual(im.size, (1200, 1500))

    def test_never_upscales(self):
        self.make("small.jpg", size=(500, 625))
        self.go(["products/small.jpg"], write=True)
        for d in ("v720", "v1200"):
            with Image.open(self.products / d / "small.jpg") as im:
                self.assertEqual(im.size, (500, 625))

    def test_transparent_png_stays_png_with_alpha(self):
        self.make("t.png", mode="RGBA", color=(255, 0, 0, 0), fmt="PNG")
        self.go(["products/t.png"], write=True)
        with Image.open(self.products / "v720" / "t.png") as im:
            self.assertEqual(im.format, "PNG")
            self.assertEqual(im.mode, "RGBA")
            self.assertEqual(im.getchannel("A").getextrema(), (0, 0))

    def test_opaque_png_and_webp_become_jpeg(self):
        self.make("o.png", mode="RGBA", color=(0, 0, 255, 255), fmt="PNG")
        self.make("w.webp", fmt="WEBP")
        self.go(["products/o.png", "products/w.webp"], write=True)
        self.assertTrue((self.products / "v720" / "o.jpg").is_file())
        self.assertTrue((self.products / "v720" / "w.jpg").is_file())

    def test_exif_orientation_is_applied(self):
        p = self.products / "r.jpg"
        im = Image.new("RGB", (1000, 500), (10, 200, 10))
        exif = im.getexif()
        exif[274] = 6  # rotate 90 degrees clockwise to display
        im.save(p, "JPEG", exif=exif)
        self.go(["products/r.jpg"], write=True)
        with Image.open(self.products / "v720" / "r.jpg") as out:
            self.assertEqual(out.size, (500, 1000))  # portrait after rotation, never above source width

    def test_icc_profile_is_kept(self):
        from PIL import ImageCms
        icc = ImageCms.ImageCmsProfile(ImageCms.createProfile("sRGB")).tobytes()
        self.make("c.jpg", icc_profile=icc)
        self.go(["products/c.jpg"], write=True)
        with Image.open(self.products / "v720" / "c.jpg") as out:
            self.assertTrue(out.info.get("icc_profile"))

    def test_second_run_skips_and_does_not_rewrite(self):
        self.make("a.jpg")
        self.go(["products/a.jpg"], write=True)
        before = (self.products / "v720" / "a.jpg").stat().st_mtime_ns
        self.log.clear()
        self.go(["products/a.jpg"], write=True)
        self.assertEqual((self.products / "v720" / "a.jpg").stat().st_mtime_ns, before)
        self.assertTrue(any("SKIP" in line for line in self.log))
        self.assertFalse(any("WROTE" in line for line in self.log))

    def test_overwrite_requires_the_flag(self):
        self.make("a.jpg")
        self.go(["products/a.jpg"], write=True)
        dest = self.products / "v720" / "a.jpg"
        dest.write_bytes(b"sentinel")
        self.go(["products/a.jpg"], write=True)
        self.assertEqual(dest.read_bytes(), b"sentinel")
        self.go(["products/a.jpg"], write=True, overwrite=True)
        self.assertNotEqual(dest.read_bytes(), b"sentinel")

    def test_stem_collision_stops_before_writing(self):
        self.make("same.jpg")
        self.make("same.png", fmt="PNG")
        with self.assertRaises(mv.VariantError):
            self.go(["products/same.jpg", "products/same.png"], write=True)
        self.assertFalse((self.products / "v720").exists())

    def test_missing_original_and_bad_paths_stop_the_run(self):
        for bad in ("products/missing.jpg", "../evil.jpg", "products/../x.jpg", "products/sub/x.jpg"):
            with self.assertRaises(mv.VariantError, msg=bad):
                self.go([bad], write=True)

    def test_originals_are_byte_identical_after_a_write_run(self):
        a = self.make("a.jpg")
        before = a.read_bytes()
        self.go(["products/a.jpg"], write=True)
        self.assertEqual(a.read_bytes(), before)

    def test_corrupt_original_is_reported_as_failed_and_others_continue(self):
        (self.products / "bad.jpg").write_bytes(b"not an image")
        self.make("ok.jpg")
        code = self.go(["products/bad.jpg", "products/ok.jpg"], write=True)
        self.assertEqual(code, 1)
        self.assertTrue((self.products / "v720" / "ok.jpg").is_file())
        self.assertFalse((self.products / "v720" / "bad.jpg").exists())

    def test_duplicate_reference_is_processed_once(self):
        self.make("a.jpg")
        self.go(["products/a.jpg", "products/a.jpg"], write=True)
        self.assertEqual(sum("WROTE" in line and "v720" in line for line in self.log), 1)


class ValidationAndAtomicityTest(unittest.TestCase):
    """Existing variants are validated, never silently trusted, and writes are atomic."""

    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.root = Path(self._tmp.name)
        self.products = self.root / "storage" / "app" / "public" / "products"
        self.products.mkdir(parents=True)
        Image.new("RGB", (2000, 2500), (200, 30, 30)).save(self.products / "a.jpg")
        self.log = []
        self.v720 = self.products / "v720" / "a.jpg"
        self.v1200 = self.products / "v1200" / "a.jpg"

    def tearDown(self):
        self._tmp.cleanup()

    def go(self, write=False, overwrite=False, paths=("products/a.jpg",)):
        self.log.clear()
        return mv.run(self.root, write, overwrite, paths=list(paths), out=self.log.append)

    def generate(self):
        self.assertEqual(self.go(write=True), 0)

    def text(self):
        return "\n".join(self.log)

    def temps(self):
        return [p for d in ("v720", "v1200") if (self.products / d).exists()
                for p in (self.products / d).iterdir() if p.name.startswith(".tmp")]

    def assert_valid(self, path, size, fmt="JPEG"):
        with Image.open(path) as im:
            im.load()
            self.assertEqual((im.format, im.size), (fmt, size))

    # ---- detection ----

    def test_valid_existing_variants_are_skipped_and_succeed(self):
        self.generate()
        before = self.v720.read_bytes()
        self.assertEqual(self.go(write=True), 0)
        self.assertEqual(self.v720.read_bytes(), before)
        self.assertIn("SKIP", self.text())
        self.assertNotIn("INVALID", self.text())

    def corrupt_cases(self):
        good = self.v720.read_bytes()
        png = io.BytesIO()
        Image.new("RGB", (720, 900)).save(png, "PNG")
        small = io.BytesIO()
        Image.new("RGB", (100, 125)).save(small, "JPEG")
        return {
            "zero-byte": b"",
            "truncated": good[: len(good) // 2],
            "garbage": b"not an image at all",
            "wrong dimensions": small.getvalue(),
            "wrong format": png.getvalue(),  # PNG data under a .jpg name
        }

    def test_each_kind_of_invalid_variant_is_reported_and_left_untouched(self):
        self.generate()
        for reason, data in self.corrupt_cases().items():
            with self.subTest(reason):
                self.v720.write_bytes(data)
                code = self.go(write=True)
                self.assertEqual(code, 1, "a clear failure status")
                self.assertEqual(self.v720.read_bytes(), data, "not overwritten without --overwrite")
                self.assertIn("INVALID", self.text())
                self.assertIn("--overwrite", self.text())
                self.assertEqual(self.temps(), [])

    def test_the_reason_names_the_problem(self):
        self.generate()
        wanted = {"zero-byte": "zero-byte", "truncated": "cannot be decoded", "wrong dimensions": "size",
                  "wrong format": "format"}
        cases = self.corrupt_cases()
        for reason, needle in wanted.items():
            with self.subTest(reason):
                self.v720.write_bytes(cases[reason])
                self.go(write=False)
                line = next(l for l in self.log if "INVALID" in l)
                self.assertIn(needle, line)

    def test_dry_run_reports_invalid_variants_and_writes_nothing(self):
        self.generate()
        self.v720.write_bytes(b"")
        self.assertEqual(self.go(write=False), 1)
        self.assertEqual(self.v720.read_bytes(), b"")
        self.assertIn("INVALID", self.text())
        self.go(write=False, overwrite=True)
        self.assertIn("WOULD REPLACE", self.text())
        self.assertEqual(self.v720.read_bytes(), b"")

    # ---- replacement ----

    def test_overwrite_replaces_every_kind_of_invalid_variant_with_a_valid_one(self):
        self.generate()
        for reason, data in self.corrupt_cases().items():
            with self.subTest(reason):
                self.v720.write_bytes(data)
                self.assertEqual(self.go(write=True, overwrite=True), 0)
                self.assert_valid(self.v720, (720, 900))
                self.assertEqual(self.temps(), [])

    def test_other_extension_variant_is_invalid_for_a_transparent_original(self):
        Image.new("RGBA", (1000, 500), (255, 0, 0, 0)).save(self.products / "t.png")
        (self.products / "v720").mkdir()
        stale = self.products / "v720" / "t.jpg"
        Image.new("RGB", (720, 360)).save(stale, "JPEG")
        before = stale.read_bytes()

        self.assertEqual(self.go(write=True, paths=["products/t.png"]), 1)
        self.assertIn("INVALID", self.text())
        self.assertEqual(stale.read_bytes(), before)
        self.assertFalse((self.products / "v720" / "t.png").exists())

        self.assertEqual(self.go(write=True, overwrite=True, paths=["products/t.png"]), 0)
        self.assert_valid(self.products / "v720" / "t.png", (720, 360), "PNG")
        self.assertFalse(stale.exists(), "the stale other-format variant is removed so it cannot shadow the new one")

    def test_png_variant_must_keep_its_alpha(self):
        Image.new("RGBA", (1000, 500), (255, 0, 0, 0)).save(self.products / "t.png")
        self.assertEqual(self.go(write=True, paths=["products/t.png"]), 0)
        flat = self.products / "v720" / "t.png"
        Image.new("RGB", (720, 360)).save(flat, "PNG")  # right format and size, but no transparency
        self.assertEqual(self.go(write=True, paths=["products/t.png"]), 1)
        self.assertIn("transparen", self.text())

    # ---- atomicity ----

    def test_success_leaves_no_temporary_files(self):
        self.generate()
        self.assertEqual(self.temps(), [])

    def test_the_final_name_never_exists_while_the_temp_file_is_validated(self):
        seen = []
        real = mv.check_image

        def spy(source, ext, expected):
            if isinstance(source, Path) and source.name.startswith(".tmp-"):
                seen.append((source.parent / "a.jpg").exists())
                self.assertEqual(source.parent, self.v720.parent if "v720" in str(source) else self.v1200.parent)
            return real(source, ext, expected)

        with mock.patch.object(mv, "check_image", side_effect=spy):
            self.generate()
        self.assertEqual(seen, [False, False], "validated as a temp file, before the final name existed")

    def test_a_failed_validation_publishes_nothing_and_cleans_up(self):
        real = mv.check_image
        fail_temp = lambda source, ext, expected: (  # noqa: E731
            "forced failure" if isinstance(source, Path) and source.name.startswith(".tmp-")
            else real(source, ext, expected))
        with mock.patch.object(mv, "check_image", side_effect=fail_temp):
            self.assertEqual(self.go(write=True), 1)
        self.assertFalse(self.v720.exists())
        self.assertFalse(self.v1200.exists())
        self.assertEqual(self.temps(), [])
        self.assertIn("FAILED", self.text())

    def test_an_interrupted_replace_keeps_the_old_file_and_cleans_up(self):
        self.generate()
        self.v720.write_bytes(b"")
        with mock.patch.object(mv.os, "replace", side_effect=OSError("disk gone")):
            self.assertEqual(self.go(write=True, overwrite=True), 1)
        self.assertEqual(self.v720.read_bytes(), b"", "the destination was not touched")
        self.assertEqual(self.temps(), [])

    def test_an_error_while_writing_the_temp_file_leaves_no_final_file(self):
        with mock.patch.object(mv.os, "fsync", side_effect=OSError("no space")):
            self.assertEqual(self.go(write=True), 1)
        self.assertFalse(self.v720.exists())
        self.assertEqual(self.temps(), [])

    def test_publish_never_clobbers_without_overwrite(self):
        d = self.products / "v720"
        d.mkdir()
        tmp, dest = d / ".tmp-x.part", d / "x.jpg"
        tmp.write_bytes(b"new")
        dest.write_bytes(b"old")
        with self.assertRaises(FileExistsError):
            mv.publish(tmp, dest, overwrite=False)
        self.assertEqual(dest.read_bytes(), b"old")
        mv.publish(tmp, dest, overwrite=True)
        self.assertEqual(dest.read_bytes(), b"new")
        self.assertFalse(tmp.exists())

    def test_leftover_temp_files_from_a_killed_run_are_reported_then_removed_on_write(self):
        self.generate()
        leftover = self.products / "v720" / ".tmp-killed.part"
        leftover.write_bytes(b"partial")
        backdate(leftover, hours=2)  # fresh temp files are kept: they may belong to a run in progress
        other = self.products / "v720" / "notes.txt"
        other.write_text("keep me")
        self.go(write=False)
        self.assertTrue(leftover.exists())
        self.assertIn("leftover", self.text())
        self.go(write=True)
        self.assertFalse(leftover.exists())
        self.assertTrue(other.exists(), "only our own temp pattern is ever removed")
        self.assert_valid(self.v720, (720, 900))

    def test_variants_and_originals_keep_the_same_names_and_quality(self):
        self.generate()
        self.assertEqual(sorted(p.name for p in (self.products / "v720").iterdir()), ["a.jpg"])
        self.assertEqual(sorted(p.name for p in (self.products / "v1200").iterdir()), ["a.jpg"])
        with Image.open(self.products / "a.jpg") as o:
            self.assertEqual(o.size, (2000, 2500))


class LayerTest(unittest.TestCase):
    """Publishing, permissions, cleanup and directory safety, with no image library involved
    (the validator is stubbed), so these also run where Pillow is not installed."""

    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.root = Path(self._tmp.name)
        self.products = self.root / "products"
        self.v720 = self.products / "v720"
        self.v720.mkdir(parents=True)
        self.dest = self.v720 / "x.jpg"
        ok = mock.patch.object(mv, "check_image", return_value=None)
        ok.start()
        self.addCleanup(ok.stop)

    def tearDown(self):
        self._tmp.cleanup()

    def temps(self):
        return [p.name for p in self.v720.iterdir() if p.name.startswith(".tmp")]

    # ---- permissions (H1) ----

    @unittest.skipUnless(os.name == "posix", "POSIX file modes")
    def test_published_variants_are_world_readable_whatever_the_umask(self):
        old = os.umask(0o077)  # a strict umask must not leak into public images
        try:
            mv.write_atomically(b"data", self.dest, "jpg", (1, 1), overwrite=False)
            self.assertEqual(stat_mode(self.dest), 0o644)
            mv.write_atomically(b"data2", self.dest, "jpg", (1, 1), overwrite=True)
            self.assertEqual(stat_mode(self.dest), 0o644)
        finally:
            os.umask(old)
        self.assertEqual(mv.PUBLIC_FILE_MODE, 0o644)

    def test_the_mode_is_applied_before_the_file_is_published(self):
        seen = []
        real = mv.publish

        def spy(tmp, dest, overwrite):
            seen.append(stat_mode(tmp) if os.name == "posix" else mv.PUBLIC_FILE_MODE)
            return real(tmp, dest, overwrite)

        with mock.patch.object(mv, "publish", side_effect=spy):
            mv.write_atomically(b"d", self.dest, "jpg", (1, 1), overwrite=False)
        self.assertEqual(seen, [0o644])

    def test_a_chmod_failure_publishes_nothing(self):
        with mock.patch.object(mv.os, "chmod", side_effect=PermissionError("no")):
            with self.assertRaises(PermissionError):
                mv.write_atomically(b"d", self.dest, "jpg", (1, 1), overwrite=False)
        self.assertFalse(self.dest.exists())
        self.assertEqual(self.temps(), [])

    # ---- hard links (L1, L3) ----

    def test_only_real_hard_link_unsupported_errors_count(self):
        for code in (errno.EPERM, errno.ENOSYS):
            self.assertTrue(mv.link_unsupported(OSError(code, "x")), code)
        for name in ("ENOTSUP", "EOPNOTSUPP"):
            if hasattr(errno, name):
                self.assertTrue(mv.link_unsupported(OSError(getattr(errno, name), "x")), name)
        for code in (errno.EACCES, errno.ENOSPC, errno.EIO, errno.ENOENT):
            self.assertFalse(mv.link_unsupported(OSError(code, "x")), code)

        class WinError(OSError):
            def __init__(self, winerror):
                super().__init__(0, "x")
                self.winerror = winerror

        self.assertTrue(mv.link_unsupported(WinError(1)))
        self.assertTrue(mv.link_unsupported(WinError(50)))
        self.assertFalse(mv.link_unsupported(WinError(5)))  # access denied

    def test_publish_never_replaces_an_existing_destination(self):
        (self.v720 / ".tmp-n.part").write_bytes(b"new")
        self.dest.write_bytes(b"old")
        with self.assertRaises(FileExistsError):
            mv.publish(self.v720 / ".tmp-n.part", self.dest, overwrite=False)
        self.assertEqual(self.dest.read_bytes(), b"old")

    def test_a_stale_exists_check_cannot_make_publish_clobber(self):
        # There is no check-then-replace step: even if exists() wrongly says "free", the link refuses.
        (self.v720 / ".tmp-n.part").write_bytes(b"new")
        self.dest.write_bytes(b"old")
        real = Path.exists
        with mock.patch.object(Path, "exists", lambda self_: False if self_ == self.dest else real(self_)):
            with self.assertRaises(FileExistsError):
                mv.publish(self.v720 / ".tmp-n.part", self.dest, overwrite=False)
        self.assertEqual(self.dest.read_bytes(), b"old")

    def test_other_link_errors_are_raised_and_never_fall_back(self):
        (self.v720 / ".tmp-n.part").write_bytes(b"new")
        self.dest.write_bytes(b"old")
        boom = AssertionError("must not be reached")
        with mock.patch.object(mv.os, "link", side_effect=PermissionError(errno.EACCES, "denied")), \
                mock.patch.object(mv.os, "replace", side_effect=boom), \
                mock.patch.object(mv.os, "rename", side_effect=boom):
            with self.assertRaises(PermissionError):
                mv.publish(self.v720 / ".tmp-n.part", self.dest, overwrite=False)
        self.assertEqual(self.dest.read_bytes(), b"old")

    def test_without_hard_links_and_without_an_atomic_no_clobber_rename_it_fails_clearly(self):
        (self.v720 / ".tmp-n.part").write_bytes(b"new")
        boom = AssertionError("no replace/rename/copy fallback may be used")
        with mock.patch.object(mv.os, "link", side_effect=OSError(errno.EPERM, "no links")), \
                mock.patch.object(mv, "rename_refuses_to_replace", return_value=False), \
                mock.patch.object(mv.os, "replace", side_effect=boom), \
                mock.patch.object(mv.os, "rename", side_effect=boom), \
                mock.patch("shutil.copyfile", side_effect=boom):
            with self.assertRaises(mv.PublishUnsupported) as ctx:
                mv.publish(self.v720 / ".tmp-n.part", self.dest, overwrite=False)
        self.assertIn("hard links", str(ctx.exception))
        self.assertIn("--overwrite", str(ctx.exception))
        self.assertFalse(self.dest.exists())

    def test_overwrite_still_works_without_hard_links(self):
        (self.v720 / ".tmp-n.part").write_bytes(b"new")
        self.dest.write_bytes(b"old")
        with mock.patch.object(mv.os, "link", side_effect=OSError(errno.EPERM, "no links")):
            mv.publish(self.v720 / ".tmp-n.part", self.dest, overwrite=True)
        self.assertEqual(self.dest.read_bytes(), b"new")

    @unittest.skipUnless(os.name == "nt", "os.rename refuses to replace only on Windows")
    def test_windows_rename_fallback_never_replaces(self):
        (self.v720 / ".tmp-n.part").write_bytes(b"new")
        self.dest.write_bytes(b"old")
        with mock.patch.object(mv.os, "link", side_effect=OSError(errno.EPERM, "no links")):
            with self.assertRaises(FileExistsError):
                mv.publish(self.v720 / ".tmp-n.part", self.dest, overwrite=False)
            self.assertEqual(self.dest.read_bytes(), b"old")
            self.dest.unlink()
            mv.publish(self.v720 / ".tmp-n.part", self.dest, overwrite=False)
        self.assertEqual(self.dest.read_bytes(), b"new")
        self.assertFalse((self.v720 / ".tmp-n.part").exists())

    def test_concurrent_publishers_one_wins_and_nobody_clobbers(self):
        workers = 8
        barrier = threading.Barrier(workers)
        real = mv.publish

        def synced(tmp, dest, overwrite):
            barrier.wait(timeout=10)  # every worker has a validated temp file before any publishes
            return real(tmp, dest, overwrite)

        outcomes = []

        def work(i):
            try:
                mv.write_atomically(f"payload-{i}".encode(), self.dest, "jpg", (1, 1), overwrite=False)
                outcomes.append("won")
            except FileExistsError:
                outcomes.append("lost")

        with mock.patch.object(mv, "publish", side_effect=synced):
            threads = [threading.Thread(target=work, args=(i,)) for i in range(workers)]
            [t.start() for t in threads]
            [t.join(timeout=30) for t in threads]
        self.assertEqual(sorted(outcomes), ["lost"] * (workers - 1) + ["won"])
        self.assertRegex(self.dest.read_bytes().decode(), r"^payload-\d$", "one complete payload, never a mix")
        self.assertEqual(self.temps(), [])

    # ---- no partial final files ----

    def test_no_partial_final_file_whichever_step_fails(self):
        steps = {
            "fsync": mock.patch.object(mv.os, "fsync", side_effect=OSError("no space")),
            "chmod": mock.patch.object(mv.os, "chmod", side_effect=OSError("denied")),
            "validation": mock.patch.object(mv, "check_image", return_value="forced"),
            "publish": mock.patch.object(mv, "publish", side_effect=OSError("disk gone")),
        }
        for name, patcher in steps.items():
            with self.subTest(name), patcher:
                with self.assertRaises(Exception):
                    mv.write_atomically(b"d", self.dest, "jpg", (1, 1), overwrite=False)
                self.assertFalse(self.dest.exists())
                self.assertEqual(self.temps(), [])

    # ---- directory durability (L4) ----

    def test_the_directory_is_synced_after_publishing_not_before(self):
        order = []
        real_dir_sync = mv.fsync_directory

        def spy(directory):
            order.append(("dir-sync", self.dest.exists(), directory))
            return real_dir_sync(directory)

        with mock.patch.object(mv, "fsync_directory", side_effect=spy):
            mv.write_atomically(b"d", self.dest, "jpg", (1, 1), overwrite=False)
        self.assertEqual(order, [("dir-sync", True, self.v720)])

    @unittest.skipUnless(hasattr(os, "O_DIRECTORY"), "POSIX directory fsync")
    def test_posix_directory_fsync_is_called_on_a_directory(self):
        real = os.fsync
        kinds = []

        def spy(fd):
            kinds.append(stat_is_dir(fd))
            return real(fd)

        with mock.patch.object(mv.os, "fsync", side_effect=spy):
            self.assertTrue(mv.fsync_directory(self.v720))
            mv.write_atomically(b"d", self.dest, "jpg", (1, 1), overwrite=False)
        self.assertEqual(kinds, [True, False, True], "directory, the temp file, then the directory again")

    @unittest.skipUnless(hasattr(os, "O_DIRECTORY"), "POSIX directory fsync")
    def test_a_filesystem_that_rejects_directory_fsync_is_tolerated(self):
        real = os.fsync

        def picky(fd):
            if stat_is_dir(fd):
                raise OSError(errno.EINVAL, "not supported")
            return real(fd)

        with mock.patch.object(mv.os, "fsync", side_effect=picky):
            self.assertFalse(mv.fsync_directory(self.v720))
            mv.write_atomically(b"d", self.dest, "jpg", (1, 1), overwrite=False)
        self.assertTrue(self.dest.exists())

    @unittest.skipIf(hasattr(os, "O_DIRECTORY"), "Windows cannot open directories")
    def test_windows_skips_directory_fsync_without_failing(self):
        self.assertFalse(mv.fsync_directory(self.v720))
        mv.write_atomically(b"d", self.dest, "jpg", (1, 1), overwrite=False)
        self.assertTrue(self.dest.exists())

    # ---- leftover temp files (M1) ----

    def clean(self, write=True, now=None):
        stats = {"cleanup_failed": 0}
        log = []
        mv.clean_leftovers([self.v720], write, stats, log.append, now=now)
        return stats, "\n".join(log)

    def test_fresh_temp_files_are_kept_old_ones_are_removed(self):
        fresh, old = self.v720 / ".tmp-fresh.part", self.v720 / ".tmp-old.part"
        fresh.write_bytes(b"x")
        old.write_bytes(b"x")
        backdate(old, hours=2)
        _, text = self.clean()
        self.assertTrue(fresh.exists())
        self.assertFalse(old.exists())
        self.assertIn("recent temp file kept", text)
        self.assertIn("CLEANED", text)

    def test_the_age_threshold_is_documented_and_one_hour(self):
        self.assertEqual(mv.TEMP_MAX_AGE_SECONDS, 3600)
        edge = self.v720 / ".tmp-edge.part"
        edge.write_bytes(b"x")
        mtime = edge.stat().st_mtime
        self.clean(now=mtime + 3599)
        self.assertTrue(edge.exists())
        self.clean(now=mtime + 3601)
        self.assertFalse(edge.exists())

    def test_dry_run_never_deletes_an_old_temp_file(self):
        old = self.v720 / ".tmp-old.part"
        old.write_bytes(b"x")
        backdate(old, hours=5)
        _, text = self.clean(write=False)
        self.assertTrue(old.exists())
        self.assertIn("removed by --write", text)

    def test_only_the_tmp_part_pattern_is_ever_touched_and_never_recursively(self):
        keep = [self.v720 / "notes.txt", self.v720 / ".tmp-x.jpg", self.v720 / "a.part", self.v720 / "x.jpg"]
        for f in keep:
            f.write_bytes(b"x")
            backdate(f, hours=9)
        sub = self.v720 / "sub"
        sub.mkdir()
        nested = sub / ".tmp-nested.part"
        nested.write_bytes(b"x")
        backdate(nested, hours=9)
        a_dir = self.v720 / ".tmp-dir.part"
        a_dir.mkdir()
        self.clean()
        for f in keep + [nested]:
            self.assertTrue(f.exists(), f.name)
        self.assertTrue(a_dir.is_dir(), "a directory is never removed")

    def test_cleanup_errors_are_reported_and_do_not_stop_the_run(self):
        busy, other = self.v720 / ".tmp-busy.part", self.v720 / ".tmp-other.part"
        for f in (busy, other):
            f.write_bytes(b"x")
            backdate(f, hours=3)
        real = Path.unlink

        def unlink(self_, *a, **k):
            if self_.name == ".tmp-busy.part":
                raise PermissionError(errno.EACCES, "in use by another process")
            return real(self_, *a, **k)

        with mock.patch.object(Path, "unlink", unlink):
            stats, text = self.clean()
        self.assertEqual(stats["cleanup_failed"], 1)
        self.assertIn("CLEANUP-FAILED", text)
        self.assertTrue(busy.exists())
        self.assertFalse(other.exists(), "the other leftover is still cleaned")

    def test_a_temp_file_another_process_just_removed_is_not_an_error(self):
        gone = self.v720 / ".tmp-gone.part"
        gone.write_bytes(b"x")
        backdate(gone, hours=3)
        real = Path.unlink

        def racing(self_, *a, **k):
            if self_.name == ".tmp-gone.part":
                real(self_)
                raise FileNotFoundError(str(self_))
            return real(self_, *a, **k)

        with mock.patch.object(Path, "unlink", racing):
            stats, text = self.clean()
        self.assertEqual(stats["cleanup_failed"], 0)
        self.assertIn("already removed", text)

    def test_a_symlink_named_like_a_temp_file_is_left_alone(self):
        target = self.root / "precious.txt"
        target.write_text("keep")
        link = self.v720 / ".tmp-link.part"
        try:
            os.symlink(target, link)
        except (OSError, NotImplementedError):
            self.skipTest("cannot create symlinks here")
        self.clean(now=time.time() + 99999)
        self.assertTrue(link.is_symlink())
        self.assertEqual(target.read_text(), "keep")

    # ---- symlinked / junctioned variant directories (L2) ----

    def test_a_linked_variant_directory_is_refused(self):
        outside = self.root / "outside"
        outside.mkdir()
        (outside / ".tmp-old.part").write_bytes(b"x")
        backdate(outside / ".tmp-old.part", hours=9)
        self.v720.rmdir()
        if not link_dir(self.v720, outside):
            self.skipTest("cannot create a symlink or junction here")
        with self.assertRaises(mv.VariantError) as ctx:
            mv.check_variant_dir(self.products, 720)
        self.assertIn("symlink/junction", str(ctx.exception))

    def test_a_link_to_another_variant_directory_is_refused_too(self):
        v1200 = self.products / "v1200"
        v1200.mkdir()
        self.v720.rmdir()
        if not link_dir(self.v720, v1200):
            self.skipTest("cannot create a symlink or junction here")
        with self.assertRaises(mv.VariantError):
            mv.check_variant_dir(self.products, 720)

    def test_real_and_missing_variant_directories_are_accepted(self):
        self.assertEqual(mv.check_variant_dir(self.products, 720), self.v720)
        self.assertEqual(mv.check_variant_dir(self.products, 1200), self.products / "v1200")
        self.assertFalse((self.products / "v1200").exists(), "checking never creates anything")


def stat_mode(path):
    return os.stat(path).st_mode & 0o777


def stat_is_dir(fd):
    import stat as _stat
    return _stat.S_ISDIR(os.fstat(fd).st_mode)


class RunLevelHardeningTest(unittest.TestCase):
    """The same protections seen through run(), with synthetic images."""

    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.root = Path(self._tmp.name)
        self.products = self.root / "storage" / "app" / "public" / "products"
        self.products.mkdir(parents=True)
        Image.new("RGB", (2000, 2500), (200, 30, 30)).save(self.products / "a.jpg")
        Image.new("RGBA", (1000, 500), (255, 0, 0, 0)).save(self.products / "t.png")
        self.log = []

    def tearDown(self):
        self._tmp.cleanup()

    def go(self, paths=("products/a.jpg",), write=True, overwrite=False):
        self.log.clear()
        return mv.run(self.root, write, overwrite, paths=list(paths), out=self.log.append)

    def text(self):
        return "\n".join(self.log)

    def temps(self):
        return [p for d in ("v720", "v1200") if (self.products / d).exists()
                for p in (self.products / d).iterdir() if p.name.startswith(".tmp")]

    # ---- stale alternate format (M2) ----

    def stale_setup(self):
        """A transparent original whose v720 folder holds a stale opaque .jpg."""
        (self.products / "v720").mkdir()
        stale = self.products / "v720" / "t.jpg"
        Image.new("RGB", (720, 360)).save(stale, "JPEG")
        return stale, self.products / "v720" / "t.png"

    def failing_stale_unlink(self):
        real = Path.unlink

        def unlink(self_, *a, **k):
            if self_.name == "t.jpg":
                raise PermissionError(errno.EACCES, "file in use")
            return real(self_, *a, **k)

        return mock.patch.object(Path, "unlink", unlink)

    def test_a_failed_stale_delete_is_a_failure_that_keeps_being_reported(self):
        stale, png = self.stale_setup()
        with self.failing_stale_unlink():
            self.assertEqual(self.go(["products/t.png"], overwrite=True), 1)
        text = self.text()
        self.assertIn("STALE-FAILED", text)
        self.assertRegex(text, r"WROTE|REPLACED", "publishing is reported as a success of its own")
        self.assertNotIn("FAILED  t v720", text, "and not as a publishing failure")
        self.assertTrue(png.exists() and stale.exists())

        # A later plain run: the valid .png existing must not turn this into a success.
        before = (png.read_bytes(), stale.read_bytes())
        self.assertEqual(self.go(["products/t.png"]), 1)
        self.assertIn("STALE", self.text())
        self.assertEqual((png.read_bytes(), stale.read_bytes()), before, "nothing is changed without --overwrite")

        # Once the file can be deleted, --overwrite fixes it and the run is clean.
        self.assertEqual(self.go(["products/t.png"], overwrite=True), 0)
        self.assertFalse(stale.exists())
        self.assertEqual(self.go(["products/t.png"]), 0)

    def test_a_stale_png_next_to_a_valid_jpeg_is_reported_too(self):
        self.assertEqual(self.go(), 0)
        stale = self.products / "v720" / "a.png"
        Image.new("RGBA", (720, 900)).save(stale)
        self.assertEqual(self.go(), 1)
        self.assertIn("STALE", self.text())
        self.assertTrue(stale.exists())
        self.assertEqual(self.go(overwrite=True), 0)
        self.assertFalse(stale.exists())

    def test_dry_run_never_deletes_a_stale_variant(self):
        stale, _ = self.stale_setup()
        for overwrite in (False, True):
            with self.subTest(overwrite=overwrite):
                self.go(["products/t.png"], write=False, overwrite=overwrite)
                self.assertTrue(stale.exists())
                self.assertFalse((self.products / "v720" / "t.png").exists())
        self.assertIn("WOULD REMOVE", self.text())

    def test_the_stale_variant_stays_until_the_new_one_is_published(self):
        stale, png = self.stale_setup()
        with mock.patch.object(mv, "publish", side_effect=OSError("disk gone")):
            self.assertEqual(self.go(["products/t.png"], overwrite=True), 1)
        self.assertTrue(stale.exists(), "a usable variant exists throughout")
        self.assertFalse(png.exists())
        self.assertEqual(self.temps(), [])

    # ---- publishing races (L3) ----

    def lose_the_race(self, content):
        real = mv.write_atomically

        def racing(data, dest, ext, expected, overwrite):
            if dest.name == "a.jpg" and dest.parent.name == "v720":
                dest.write_bytes(content(data))  # the other process publishes first
                raise FileExistsError(str(dest))
            return real(data, dest, ext, expected, overwrite)

        return mock.patch.object(mv, "write_atomically", racing)

    def test_losing_a_race_to_a_valid_file_is_a_skip_not_a_failure(self):
        with self.lose_the_race(lambda data: data):
            self.assertEqual(self.go(), 0)
        self.assertIn("another process published a valid variant first", self.text())
        self.assertNotIn("FAILED", self.text())
        with Image.open(self.products / "v720" / "a.jpg") as im:
            im.load()

    def test_losing_a_race_to_an_invalid_file_is_reported_and_left_alone(self):
        with self.lose_the_race(lambda data: b"junk"):
            self.assertEqual(self.go(), 1)
        self.assertIn("INVALID", self.text())
        self.assertEqual((self.products / "v720" / "a.jpg").read_bytes(), b"junk")

    def test_missing_hard_link_support_is_a_clear_failure_not_a_silent_fallback(self):
        with mock.patch.object(mv.os, "link", side_effect=OSError(errno.EPERM, "no links")), \
                mock.patch.object(mv, "rename_refuses_to_replace", return_value=False):
            self.assertEqual(self.go(), 1)
        self.assertIn("hard links", self.text())
        self.assertFalse((self.products / "v720" / "a.jpg").exists())
        self.assertEqual(self.temps(), [])

    def test_a_publish_error_leaves_no_partial_final_file(self):
        for name, patcher in {
            "fsync": mock.patch.object(mv.os, "fsync", side_effect=OSError("no space")),
            "chmod": mock.patch.object(mv.os, "chmod", side_effect=OSError("denied")),
            "publish": mock.patch.object(mv, "publish", side_effect=OSError("disk gone")),
        }.items():
            with self.subTest(name), patcher:
                self.assertEqual(self.go(), 1)
                self.assertFalse((self.products / "v720" / "a.jpg").exists())
                self.assertEqual(self.temps(), [])

    # ---- run-level cleanup and links ----

    def test_run_keeps_fresh_temp_files_and_cleans_old_ones(self):
        self.go()
        fresh, old = self.products / "v720" / ".tmp-fresh.part", self.products / "v720" / ".tmp-old.part"
        fresh.write_bytes(b"x")
        old.write_bytes(b"x")
        backdate(old, hours=2)
        self.assertEqual(self.go(), 0)
        self.assertTrue(fresh.exists())
        self.assertFalse(old.exists())

    def test_a_cleanup_failure_is_reported_and_the_rest_of_the_run_completes(self):
        self.go()
        old = self.products / "v720" / ".tmp-old.part"
        old.write_bytes(b"x")
        backdate(old, hours=2)
        real = Path.unlink

        def unlink(self_, *a, **k):
            if self_.name == ".tmp-old.part":
                raise PermissionError(errno.EACCES, "in use")
            return real(self_, *a, **k)

        with mock.patch.object(Path, "unlink", unlink):
            Image.new("RGB", (800, 1000)).save(self.products / "b.jpg")
            self.assertEqual(self.go(["products/a.jpg", "products/b.jpg"]), 1)
        self.assertIn("CLEANUP-FAILED", self.text())
        self.assertTrue((self.products / "v720" / "b.jpg").exists(), "the run still processed every image")

    def test_a_linked_variant_directory_stops_the_run_before_any_write_or_cleanup(self):
        outside = self.root / "outside"
        outside.mkdir()
        old = outside / ".tmp-old.part"
        old.write_bytes(b"x")
        backdate(old, hours=9)
        if not link_dir(self.products / "v720", outside):
            self.skipTest("cannot create a symlink or junction here")
        for write in (True, False):
            with self.subTest(write=write):
                with self.assertRaises(mv.VariantError):
                    self.go(write=write)
        self.assertEqual(sorted(p.name for p in outside.iterdir()), [".tmp-old.part"])
        self.assertFalse((self.products / "v1200").exists(), "nothing was created either")

    def test_main_reports_a_linked_directory_with_exit_status_2(self):
        outside = self.root / "outside"
        outside.mkdir()
        if not link_dir(self.products / "v1200", outside):
            self.skipTest("cannot create a symlink or junction here")
        with mock.patch.object(mv, "referenced_paths", return_value=["products/a.jpg"]):
            self.assertEqual(mv.main(["--project-root", str(self.root)]), 2)
        self.assertEqual(list(outside.iterdir()), [])

    def test_a_symlinked_variant_file_is_reported_not_trusted(self):
        self.go()
        real = self.products / "v720" / "a.jpg"
        elsewhere = self.root / "elsewhere.jpg"
        real.replace(elsewhere)
        try:
            os.symlink(elsewhere, real)
        except (OSError, NotImplementedError):
            self.skipTest("cannot create file symlinks here")
        self.assertEqual(self.go(), 1)
        self.assertIn("symbolic link", self.text())
        self.assertTrue(real.is_symlink())

    @unittest.skipUnless(os.name == "posix", "POSIX file modes")
    def test_generated_variants_are_world_readable(self):
        old = os.umask(0o077)
        try:
            self.assertEqual(self.go(), 0)
        finally:
            os.umask(old)
        for d in ("v720", "v1200"):
            self.assertEqual(stat_mode(self.products / d / "a.jpg"), 0o644)


if __name__ == "__main__":
    unittest.main(verbosity=2)
