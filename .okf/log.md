# Log

## 2026-12-26

* **Version**: 0.12.1 in `composer.json` and `PHP_POSI_VERSION` (`php_posi.h`). No API or behaviour change.
* **Tests**: the suite needs posi and PHP's own extensions only, and skips nothing. The test that shared a listener across ext-parallel threads is one that shares it with a forked process, which accepts on its own `posix_dup` copy; no test runs `posix_socket_fdopen` on a second thread now. 100 passed on Homebrew PHP 8.4, 8.5 and 8.6, NTS and ZTS.
* **CI**: one job per system, each building and testing every PHP of that system: Sequoia, Tahoe and Golden Gate on the runner its `RUNNER_MACOS_*` variable names (`.github/scripts/cells.sh`), and Trixie, Noble and Resolute on x86, Arm64 and 32-bit ARM in the release's own container with the PHPs its users install (`.github/scripts/linux-cells.sh`). Modules are cached by their sources, the suite has a five-minute limit, and a pushed tag starts no suite.

## 2026-12-18

* **Version**: 0.12.0 in `composer.json` and `PHP_POSI_VERSION` (`php_posi.h`); `branch-alias` `dev-main` is `0.12.x-dev`. No API or behaviour change.
* **32-bit PHP**: `posix_chown`, `posix_fchown` and `posi_set_baud_rate` refused every value on `armhf`, because their upper bound was `(zend_long) UINT32_MAX`, which is -1 where `zend_long` is 32 bits. The bound is `ZEND_LONG_MAX` there now ([module](/architecture/module.md)). Nothing else in the C changed.
* **Tests**: Pest v5, since Pest v4 does not install on PHP 8.6. The suite passes on 32-bit ARM and on glibc 2.42 and later: an address or handle is asserted non-zero, not positive; `TIOCGPTN` is passed as an int on either width; the `PHP_INT_MAX` range checks assert the `ValueError` on 64-bit and the call's own answer on 32-bit; `B9600` is 9600 or 015, since glibc 2.42 names a speed by its rate. The two-process shared memory test forks its child with `pcntl_fork()`; it used to start a new `php -r`, which has posi only where posi is installed, so it failed in CI, where the module is loaded with `-d extension=`.
* **CI**: builds and tests PHP 8.6 beside 8.4 and 8.5; `.github/workflows/apt.yml` asks `php-io-extensions/apt` to build and publish a pushed `v*` tag.

## 2026-12-14

* **MAP_ANON**: added for anonymous mappings through `mmap` ([constants](/api/constants.md)); POSIX since issue 8.

## 2026-12-02

* **memcpy**: `memcpy(int $dest, int $src, int $n): int`, `string.h` 1:1 ([native buffers](/api/native-buffers.md)). `$dest` lies in a live allocation, its start or inside it (the exact key first, then a walk of the live allocations), and the range rule bounds `$n`; `$src` is the caller's address, read unchecked except that 0 is refused when `$n` > 0, and a source range that shares a byte with the destination's is refused (`ValueError` on `$src`, before any byte moves), since C leaves an overlapping `memcpy` undefined. Rule 8 in AGENTS.md and the native-buffers page say so. MemoryTest 13 new; suite 95 passed, 1 skipped on Homebrew PHP 8.4 ZTS and NTS and on the Pi, from scratch builds. Ships in 0.11.1, still untagged; no version bump.

## 2026-11-08

* **Version**: 0.11.1 in `composer.json` and `PHP_POSI_VERSION` (`php_posi.h`); nothing else changed.

* **Aligned memory**: `posix_memalign(?int &$memptr, int $alignment, int $size): int`, `sysconf(int $name): int`, `_SC_PAGESIZE` and `_SC_PAGE_SIZE` (`stdlib.h`, `unistd.h`), so a caller can have memory at a page boundary (a Metal buffer that wraps it without a copy). `posix_memalign` memory is in the same registry as `posi_mem_alloc` ([native buffers](/api/native-buffers.md)): the `posi_mem_*` functions read, write and free it; a second table marks it as the C library's, so it is freed with `free`. Tests: MemoryTest 5 new; the suite from its own repo setup 82 passed, 1 skipped (ZTS); NTS builds and a smoke run passes. No version bump.

* **Shared libraries**: `dlopen`, `dlsym`, `dlclose` and `RTLD_LAZY/NOW/LOCAL/GLOBAL` added, `dlfcn.h` 1:1, with a handle registry ([shared libraries](/api/shared-libraries.md)). `config.m4` checks `dlfcn.h` and links libdl where `dlopen` lives there. SharedLibraryTest 6 passed on Homebrew PHP 8.4 ZTS; NTS builds and loads. No version bump.

## 2026-10-28

* **Version**: 0.11.0 in `composer.json` and `PHP_POSI_VERSION` (`php_posi.h`); `branch-alias` `dev-main` is `0.11.x-dev`. Promoted with the Venusian 0.11 ecosystem. No API or behaviour change; built and loaded on Homebrew PHP 8.4 NTS and ZTS.

## 2026-10-20

* **listen**: `posix_listen` added, `listen(2)` 1:1, with `SOMAXCONN` registered if absent ([descriptors](/api/descriptors.md), [constants](/api/constants.md)). SocketTest 16 passed + 1 skipped on php84, zhp and the Pi. Ships in 0.10.6, still untagged.

## 2026-10-14

* **Socket descriptors**: `posix_fileno`, `posix_dup`, `posix_socket_fdopen` added for sharing one listening socket across ext-parallel threads ([descriptors](/api/descriptors.md)). Suite 67 passed on zhp and the Pi (66 + 1 skipped on php84, which has no ext-parallel), TLS handshake and four-thread accept included. `PHP_POSI_VERSION` and the composer.json `version` move to 0.10.6.

## 2026-10-11

* **README rewritten** for 0.10.5 to the php-io-extensions template: centered header with badges, problem/solution intro, two-part Basic usage sketch (ioctl on i2c-dev, with a serial-port example), per-function API in the 0.4.0 style with every hardware-free example run on php84, zhp and the Pi, requirements table, both installers, test-suite run proven from a fresh clone on php84, zhp and the Pi (55 passed, 173 assertions). No code change; `PHP_POSI_VERSION` and the composer.json `version` move to 0.10.5. Concepts untouched.

## 2026-10-04

* **Creation**: Bundle created for ext-posi 0.10.0, the plain-C rewrite: [module](/architecture/module.md), [descriptors](/api/descriptors.md), [processes](/api/processes.md), [termios](/api/termios.md), [native buffers](/api/native-buffers.md), [constants](/api/constants.md), [build](/runbooks/build.md), [upgrade from 0.9](/reference/upgrade-from-0-9.md).
