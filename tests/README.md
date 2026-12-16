# Tests

```bash
composer test         # Pest
composer qa           # format, analyse, test

composer format:php   # Pint, the Laravel preset
composer analyse:php  # PHPStan with larastan, level 5, over src/ and tools/
```

Keep a branch green on `composer qa`.

`.githooks/pre-push` runs the same checks without the formatting, so a push cannot rewrite your tree under you. A fresh clone opts in with `git config core.hooksPath .githooks`, and `git push --no-verify` skips it.

The plugin requires `supernative/desktop`, which is not on Packagist yet, and neither is its core. Copy `composer.json` to `composer.local.json`, add path repositories for your checkouts of the two, and install with `COMPOSER=composer.local.json composer update`. Git ignores both the file and its lock.

## `Unit/`

`ReleasesTest` holds the pins in `resources/releases.json` to their shape: an archive with a checksum for each platform and architecture of each line. `ReleaseUpdaterTest` covers `tools/ReleaseUpdater.php`, which the scheduled `update-node` workflow runs, against Node's index, schedule and checksums as the test hands them over.

## `Feature/`

Pest on Testbench, with desktop's providers.

`NodeRuntimeTest` and `DownloadNodeCommandTest` build a small archive laid out as Node's are, fake nodejs.org with it, and unpack it with the system's `tar`. `NodeMacroTest` starts `ChildProcess::node()` against a bridge that records each call, from the app, a PHP child, a task and a job, and through `ChildProcess::fake()`. `PackageTest` covers the config, the manifest and the checks a build makes on it.

Three tests skip on Linux. Two download Node for macOS, as the command uses the platform it runs on, and one unpacks a zip, which only the `tar` of macOS reads. CI runs the suite on macOS too.
