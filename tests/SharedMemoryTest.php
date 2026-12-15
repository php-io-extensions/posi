<?php

declare(strict_types=1);

it('creates, sizes, maps, reads, writes, unmaps, and unlinks POSIX shared memory', function () {
    $name = '/posi_test_'.getmypid().'_'.bin2hex(random_bytes(4));
    $size = 4096;

    $fd = shm_open($name, O_CREAT | O_EXCL | O_RDWR, 0600);
    expect($fd)->toBeGreaterThanOrEqual(0);

    try {
        expect(posix_ftruncate($fd, $size))->toBe(0);

        $addr = mmap(0, $size, PROT_READ | PROT_WRITE, MAP_SHARED, $fd, 0);
        expect($addr)->toBeInt()->and($addr)->toBeGreaterThan(0);

        posi_mem_write($addr, 'hello-shm', 16);
        expect(posi_mem_read($addr, 9, 16))->toBe('hello-shm');

        // posi_mem_free refuses an mmap() region
        expect(fn () => posi_mem_free($addr))->toThrow(ValueError::class, 'munmap');

        expect(munmap($addr, $size))->toBe(0);

        // After munmap, posi_mem_read refuses the address
        expect(fn () => posi_mem_read($addr, 4))->toThrow(ValueError::class);
    } finally {
        posix_close($fd);
        expect(shm_unlink($name))->toBe(0);
    }
});

it('shares pixels across two processes through shm_open and mmap', function () {
    $name = '/posi_ipc_'.getmypid().'_'.bin2hex(random_bytes(4));
    $size = 4096;

    $fd = shm_open($name, O_CREAT | O_EXCL | O_RDWR, 0600);
    expect($fd)->toBeGreaterThanOrEqual(0);
    expect(posix_ftruncate($fd, $size))->toBe(0);

    $addr = mmap(0, $size, PROT_READ | PROT_WRITE, MAP_SHARED, $fd, 0);
    expect($addr)->toBeInt()->and($addr)->toBeGreaterThan(0);

    try {
        $child_code = sprintf(
            '$fd = shm_open(%s, O_RDWR, 0); $a = mmap(0, %d, PROT_READ | PROT_WRITE, MAP_SHARED, $fd, 0); posi_mem_write($a, pack("V", 0xFF112233), 64); munmap($a, %d); posix_close($fd);',
            var_export($name, true),
            $size,
            $size,
        );

        $proc = proc_open([PHP_BINARY, '-r', $child_code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        expect($exit)->toBe(0, $stderr);
        expect(unpack('V', posi_mem_read($addr, 4, 64))[1])->toBe(0xFF112233);
    } finally {
        munmap($addr, $size);
        posix_close($fd);
        shm_unlink($name);
    }
});

it('maps anonymous private memory with no descriptor', function () {
    $size = 8192;
    $addr = mmap(0, $size, PROT_READ | PROT_WRITE, MAP_PRIVATE | MAP_ANON, -1, 0);
    expect($addr)->toBeInt()->and($addr)->toBeGreaterThan(0);

    try {
        expect(posi_mem_read($addr, 4, 4096))->toBe("\0\0\0\0");
        posi_mem_write($addr, 'pixels', 4096);
        expect(posi_mem_read($addr, 6, 4096))->toBe('pixels');
    } finally {
        expect(munmap($addr, $size))->toBe(0);
    }
});

it('reports errno on failed shm_open, shm_unlink, ftruncate, and mmap calls', function () {
    expect(shm_unlink('/posi_does_not_exist_'.getmypid()))->toBe(-1)
        ->and(posi_errno())->toBeGreaterThan(0)
        ->and(posix_ftruncate(-1, 64))->toBe(-1)
        ->and(posi_errno())->toBe(EBADF)
        ->and(mmap(0, 4096, PROT_READ, MAP_SHARED, -1, 0))->toBeFalse()
        ->and(posi_errno())->toBe(EBADF);

    expect(fn () => posix_ftruncate(0, -1))->toThrow(ValueError::class)
        ->and(fn () => mmap(0, 0, PROT_READ, MAP_SHARED, 0, 0))->toThrow(ValueError::class)
        ->and(fn () => munmap(0, 0))->toThrow(ValueError::class);
});
