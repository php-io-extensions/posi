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
        expect($addr)->toBeInt()->and($addr)->not->toBe(0);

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
    expect($addr)->toBeInt()->and($addr)->not->toBe(0);

    try {
        // A fork carries the posi this process loaded, wherever it was loaded from. The child opens the
        // object by name and maps it itself, so the two processes share only the memory.
        $child = pcntl_fork();

        if ($child === 0) {
            $theirs = shm_open($name, O_RDWR, 0);
            $mapped = mmap(0, $size, PROT_READ | PROT_WRITE, MAP_SHARED, $theirs, 0);
            posi_mem_write($mapped, pack('V', 0x7F112233), 64);
            munmap($mapped, $size);
            posix_close($theirs);
            exit(0);
        }

        pcntl_waitpid($child, $status);

        expect(pcntl_wexitstatus($status))->toBe(0)
            ->and(unpack('V', posi_mem_read($addr, 4, 64))[1])->toBe(0x7F112233);
    } finally {
        munmap($addr, $size);
        posix_close($fd);
        shm_unlink($name);
    }
});

it('maps anonymous private memory with no descriptor', function () {
    $size = 8192;
    $addr = mmap(0, $size, PROT_READ | PROT_WRITE, MAP_PRIVATE | MAP_ANON, -1, 0);
    expect($addr)->toBeInt()->and($addr)->not->toBe(0);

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
