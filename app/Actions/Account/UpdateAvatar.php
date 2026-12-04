<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Domain\Media\ImageProcessor;
use App\Domain\Media\ImageVariant;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Sets (file) or removes (null) the user's own profile picture: square 512×512 WebP under `avatars/`
 * on the `public` disk (random file name, no user id in the URL). The old file is deleted only after
 * the new path is saved. Validation (ImageProcessor::uploadRules()) and authorisation are the caller's job.
 */
final class UpdateAvatar
{
    public const string DIRECTORY = 'avatars';

    public function __construct(private readonly ImageProcessor $images) {}

    public function handle(User $user, ?UploadedFile $file): User
    {
        $path = $file === null
            ? null
            : $this->images->store($file, self::DIRECTORY, ImageVariant::Avatar);

        $old = $user->avatar_path;

        $user->forceFill(['avatar_path' => $path])->save();

        if (is_string($old) && $old !== $path) {
            $this->images->delete($old);
        }

        return $user;
    }
}
