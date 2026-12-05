<?php

declare(strict_types=1);

use App\Domain\Feedback\AppVersion;

afterEach(fn () => AppVersion::flush());

it('prefers AVANTI_VERSION', function () {
    config(['avanti.version' => 'v1.2.3']);

    expect(AppVersion::current())->toBe('v1.2.3');
});

it('reads the short commit from .git (ref file, packed-refs, detached HEAD)', function () {
    $dir = sys_get_temp_dir().'/avanti-git-'.bin2hex(random_bytes(4));
    mkdir($dir.'/refs/heads', 0777, true);
    $sha = str_repeat('a1b2c3d4e5', 4);

    file_put_contents($dir.'/HEAD', "ref: refs/heads/main\n");
    file_put_contents($dir.'/refs/heads/main', $sha."\n");
    expect(AppVersion::fromGit($dir))->toBe('a1b2c3d');

    unlink($dir.'/refs/heads/main');
    file_put_contents($dir.'/packed-refs', "# pack-refs with: peeled\n".str_repeat('f', 40)." refs/heads/main\n");
    expect(AppVersion::fromGit($dir))->toBe('fffffff');

    file_put_contents($dir.'/HEAD', str_repeat('0', 40));
    expect(AppVersion::fromGit($dir))->toBe('0000000')
        ->and(AppVersion::fromGit($dir.'/missing'))->toBeNull();
});
