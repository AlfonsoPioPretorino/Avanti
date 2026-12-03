<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Actions\Shop\UpdateShopImage;
use App\Domain\Media\ImageProcessor;
use App\Domain\Media\ImageVariant;
use App\Models\ShopMember;
use Illuminate\Http\UploadedFile;

/**
 * Sets or removes a staff member's photo: square WebP avatar under shops/{ulid}/staff.
 * The old file is deleted only after the new path is saved. Authorisation is the caller's job.
 */
final class UpdateStaffPhoto
{
    public function __construct(private readonly ImageProcessor $images) {}

    public function handle(ShopMember $member, ?UploadedFile $file): void
    {
        $path = $file === null
            ? null
            : $this->images->store($file, UpdateShopImage::directory($member->shop, 'staff'), ImageVariant::Avatar);

        $old = $member->getAttribute('photo_path');

        $member->forceFill(['photo_path' => $path])->save();

        if (is_string($old) && $old !== $path) {
            $this->images->delete($old);
        }
    }
}
