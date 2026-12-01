# Agent guidance — jovian/venusian-pixman

1. **Read [`.okf/index.md`](.okf/index.md) first.** Open only the concepts the change touches.
2. **The contract is Topside's** (`DrawingMiddleware`, `Frame`, `PixelMemory`, `PixelLayout`, `FrameRequest`, `FrameResponse`). Ask before assuming a change to it.
3. **pixman's answer, not another library's.** Every byte is what pixman makes of the call. Nothing here is made to match another library, and no test compares against one.
4. **Dependencies:** venusian/topside and ext-pixman only. Never another jovian package, not even in tests. No FFI.
5. **Tests** hold the converter to the contract through topside's kernel, with frames of the suite's own engine (`tests/Support/`), which draws with pixman's own calls: pixels read at chosen points before and after, every expected value written in the test. A test names the behavior it protects and fails when that logic is broken. Run them as [`.okf/runbooks/testing.md`](.okf/runbooks/testing.md) says: in a workbench, never the repo root.
6. **Leave nothing behind.** No `vendor/`, lock file, `composer.dev.json` or scratch file stays in the repo after a run; `.gitignore` hiding it does not make it gone.
7. **House files travel with the code.** A change that alters behavior updates `README.md`, the `.okf` concept it touches (bump `generated.at`), `.okf/log.md`, and `SECURITY.md` when what the package reads or writes changes. `.github/workflows/tests.yml` runs the suite on GitHub.
8. **Version** 0.11.0, the framework's line.
