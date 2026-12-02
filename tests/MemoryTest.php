<?php

declare(strict_types=1);

it('allocates zeroed buffers and reads back what was written, at offsets', function () {
    $ptr = posi_mem_alloc(8);

    expect(posi_mem_read($ptr, 8))->toBe(str_repeat("\0", 8));

    posi_mem_write($ptr, 'abcd');
    posi_mem_write($ptr, 'XY', 6);

    expect(posi_mem_read($ptr, 8))->toBe("abcd\0\0XY")
        ->and(posi_mem_read($ptr, 2, 2))->toBe('cd');

    posi_mem_free($ptr);
});

it('refuses ranges past the end of the buffer', function () {
    $ptr = posi_mem_alloc(4);

    expect(fn () => posi_mem_write($ptr, 'abcde'))->toThrow(ValueError::class)
        ->and(fn () => posi_mem_write($ptr, 'ab', 3))->toThrow(ValueError::class)
        ->and(fn () => posi_mem_read($ptr, 5))->toThrow(ValueError::class)
        ->and(fn () => posi_mem_read($ptr, 1, -1))->toThrow(ValueError::class)
        ->and(fn () => posi_mem_read($ptr, -1))->toThrow(ValueError::class);

    posi_mem_free($ptr);
});

it('refuses addresses it did not hand out, and a second free', function () {
    $ptr = posi_mem_alloc(4);
    posi_mem_free($ptr);

    expect(fn () => posi_mem_free($ptr))->toThrow(ValueError::class)
        ->and(fn () => posi_mem_read($ptr, 1))->toThrow(ValueError::class)
        ->and(fn () => posi_mem_write(12345, 'x'))->toThrow(ValueError::class);
});

it('treats freeing address 0 as free(NULL)', function () {
    posi_mem_free(0);

    expect(true)->toBeTrue();
});

it('refuses an empty or negative allocation', function () {
    expect(fn () => posi_mem_alloc(0))->toThrow(ValueError::class)
        ->and(fn () => posi_mem_alloc(-1))->toThrow(ValueError::class);
});

it('knows the size of a page, a power of two', function () {
    $page = sysconf(_SC_PAGESIZE);

    expect($page)->toBeGreaterThanOrEqual(4096)->and($page & ($page - 1))->toBe(0)
        ->and(sysconf(_SC_PAGE_SIZE))->toBe($page);
});

it('allocates memory at a page boundary that the posi_mem functions read, write and free', function () {
    $page = sysconf(_SC_PAGESIZE);

    expect(posix_memalign($address, $page, $page * 2))->toBe(0)
        ->and($address)->toBeGreaterThan(0)->and($address % $page)->toBe(0);

    posi_mem_write($address, 'abcd', $page * 2 - 4);

    expect(posi_mem_read($address, 4, $page * 2 - 4))->toBe('abcd')
        ->and(fn () => posi_mem_read($address, 4, $page * 2 - 3))->toThrow(ValueError::class);

    posi_mem_free($address);

    expect(fn () => posi_mem_read($address, 1))->toThrow(ValueError::class)
        ->and(fn () => posi_mem_free($address))->toThrow(ValueError::class);
});

it('answers EINVAL for an alignment that is not a power of two times a pointer, and gives no address', function () {
    expect(posix_memalign($address, 3, 64))->toBe(EINVAL)
        ->and($address)->toBe(0)->and(posi_errno())->toBe(EINVAL);
});

it('refuses a zero or negative alignment or size for posix_memalign', function () {
    expect(fn () => posix_memalign($a, 0, 64))->toThrow(ValueError::class)
        ->and(fn () => posix_memalign($a, 16, 0))->toThrow(ValueError::class)
        ->and(fn () => posix_memalign($a, -16, 64))->toThrow(ValueError::class);
});

it('hands back what sysconf reports for an unknown name as -1', function () {
    expect(sysconf(-12345))->toBe(-1)->and(posi_errno())->toBe(EINVAL);
});

it('copies into a buffer at its start and answers the destination', function () {
    $src = posi_mem_alloc(4);
    $dest = posi_mem_alloc(6);
    posi_mem_write($src, 'wxyz');

    expect(memcpy($dest, $src, 4))->toBe($dest)
        ->and(posi_mem_read($dest, 6))->toBe("wxyz\0\0");

    posi_mem_free($dest);
    posi_mem_free($src);
});

it('copies to an address inside a buffer, up to its end', function () {
    $src = posi_mem_alloc(4);
    $dest = posi_mem_alloc(6);
    posi_mem_write($src, 'wxyz');

    expect(memcpy($dest + 3, $src + 1, 3))->toBe($dest + 3)
        ->and(posi_mem_read($dest, 6))->toBe("\0\0\0xyz");

    posi_mem_free($dest);
    posi_mem_free($src);
});

it('accepts one past the end of a buffer with nothing to copy, as posi_mem_write does an offset at the end', function () {
    $src = posi_mem_alloc(1);
    $dest = posi_mem_alloc(4);

    expect(memcpy($dest + 4, $src, 0))->toBe($dest + 4)
        ->and(fn () => memcpy($dest + 4, $src, 1))->toThrow(ValueError::class, 'past the end of the 4-byte buffer');

    posi_mem_free($dest);
    posi_mem_free($src);
});

it('refuses a destination in no buffer', function () {
    $src = posi_mem_alloc(1);

    expect(fn () => memcpy(12345, $src, 1))->toThrow(ValueError::class, 'memcpy(): Argument #1 ($dest) must be an address inside a buffer');

    posi_mem_free($src);
});

it('refuses a destination in a freed buffer', function () {
    $src = posi_mem_alloc(1);
    $dest = posi_mem_alloc(4);
    posi_mem_free($dest);

    expect(fn () => memcpy($dest, $src, 1))->toThrow(ValueError::class, 'Argument #1 ($dest)')
        ->and(fn () => memcpy($dest + 1, $src, 1))->toThrow(ValueError::class, 'Argument #1 ($dest)');

    posi_mem_free($src);
});

it('refuses a copy past the end of the destination buffer', function () {
    $src = posi_mem_alloc(8);
    $dest = posi_mem_alloc(4);

    expect(fn () => memcpy($dest, $src, 5))->toThrow(ValueError::class, 'Argument #3 ($n) puts the range past the end of the 4-byte buffer')
        ->and(fn () => memcpy($dest + 2, $src, 3))->toThrow(ValueError::class, 'Argument #3 ($n)')
        ->and(fn () => memcpy($dest + 2, $src, PHP_INT_MAX))->toThrow(ValueError::class, 'Argument #3 ($n)')
        ->and(posi_mem_read($dest, 4))->toBe("\0\0\0\0");

    posi_mem_free($dest);
    posi_mem_free($src);
});

it('refuses a negative length', function () {
    $src = posi_mem_alloc(1);
    $dest = posi_mem_alloc(4);

    expect(fn () => memcpy($dest, $src, -1))->toThrow(ValueError::class, 'Argument #3 ($n) must be greater than or equal to 0');

    posi_mem_free($dest);
    posi_mem_free($src);
});

it('refuses a source of 0 when there is something to copy, and copies nothing from it when n is 0', function () {
    $dest = posi_mem_alloc(4);

    expect(fn () => memcpy($dest, 0, 1))->toThrow(ValueError::class, 'Argument #2 ($src) must not be 0')
        ->and(memcpy($dest, 0, 0))->toBe($dest);

    posi_mem_free($dest);
});

it('copies into memory posix_memalign made, at its start and inside it', function () {
    $page = sysconf(_SC_PAGESIZE);
    $src = posi_mem_alloc(4);
    posi_mem_write($src, 'abcd');
    posix_memalign($dest, $page, $page);

    expect(memcpy($dest, $src, 2))->toBe($dest)
        ->and(memcpy($dest + $page - 2, $src + 2, 2))->toBe($dest + $page - 2)
        ->and(posi_mem_read($dest, 2))->toBe('ab')
        ->and(posi_mem_read($dest, 2, $page - 2))->toBe('cd')
        ->and(fn () => memcpy($dest + $page - 1, $src, 2))->toThrow(ValueError::class, 'Argument #3 ($n)');

    posi_mem_free($dest);
    posi_mem_free($src);
});

it('refuses a copy whose source overlaps the destination ahead of it, and leaves the buffer as it was', function () {
    $b = posi_mem_alloc(8);
    posi_mem_write($b, 'abcdefgh');

    expect(fn () => memcpy($b + 2, $b, 4))->toThrow(ValueError::class, 'memcpy(): Argument #2 ($src) must not overlap the 4 bytes at $dest')
        ->and(posi_mem_read($b, 8))->toBe('abcdefgh');

    posi_mem_free($b);
});

it('refuses a copy whose source overlaps the destination behind it, and leaves the buffer as it was', function () {
    $b = posi_mem_alloc(8);
    posi_mem_write($b, 'abcdefgh');

    expect(fn () => memcpy($b, $b + 3, 4))->toThrow(ValueError::class, 'Argument #2 ($src) must not overlap')
        ->and(posi_mem_read($b, 8))->toBe('abcdefgh');

    posi_mem_free($b);
});

it('refuses a copy onto its own source, and leaves the buffer as it was', function () {
    $b = posi_mem_alloc(8);
    posi_mem_write($b, 'abcdefgh');

    expect(fn () => memcpy($b + 1, $b + 1, 1))->toThrow(ValueError::class, 'Argument #2 ($src) must not overlap')
        ->and(memcpy($b + 1, $b + 1, 0))->toBe($b + 1)
        ->and(posi_mem_read($b, 8))->toBe('abcdefgh');

    posi_mem_free($b);
});

it('copies from the same buffer when the two ranges only touch', function () {
    $b = posi_mem_alloc(8);
    posi_mem_write($b, 'abcd');

    expect(memcpy($b + 4, $b, 4))->toBe($b + 4)
        ->and(posi_mem_read($b, 8))->toBe('abcdabcd');

    posi_mem_free($b);
});
