# Reproduce the local checks

From the repository root, with PHP CLI installed:

```sh
php tests/domain.php
```

The CSV exchange and language fixtures are invoked by the runtime suite, not standalone scripts.

For the isolated WordPress runtime (requires Node/npm, Python 3, POSIX shell and internet to download the pinned test tooling):

```sh
mkdir -p asset
sh tests/run-runtime.sh
```

The script mounts a temporary copy in WordPress Playground CLI **3.1.66**, runs the PHP parser and plugin activation/tests, then removes the temporary mount. Runtime output is written to `asset/runtime-results.json`. This tooling download is separate from the plugin: the plugin itself makes no external requests. The runner is not an interactive browser or a physical warehouse test.

The initial published 0.3.0 evidence is `test-results/0.3.0-runtime.json`: **32 domain + 64 runtime checks**, WordPress 7.2 / PHP 8.3.36. The runner checks the same runtime total. Test failures should be reported with synthetic reproduction data, not a customer's inventory dump.
