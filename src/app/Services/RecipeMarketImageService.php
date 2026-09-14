<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Exceptions\RecipeStateException;
use App\Models\RecipeMarketImage;
use App\Models\RecipeMarketListing;
use App\Models\RecipeMarketProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class RecipeMarketImageService
{
    public const MAX_IMAGES = 5;

    public const MAX_BYTES = 10485760;

    public const MAX_DIMENSION = 4096;

    private const DISK = 'market-private';

    private const ALLOWED_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private readonly AuditLogService $audit) {}

    public function uploadListing(RecipeMarketListing $listing, UploadedFile $file, User $actor): RecipeMarketImage
    {
        return DB::transaction(function () use ($listing, $file, $actor): RecipeMarketImage {
            $listing = RecipeMarketListing::query()->lockForUpdate()->findOrFail($listing->id);
            $this->assertOwner($listing, $actor);
            if (in_array($listing->status, ['PUBLIC', 'LINK', 'SUSPENDED', 'ARCHIVED'], true)) {
                throw new RecipeStateException('公開済みまたは停止中のListingへ画像を変更できません。');
            }
            if ($listing->images()->whereIn('status', ['PENDING', 'PROCESSING', 'READY'])->count() >= self::MAX_IMAGES) {
                throw new RecipeStateException('Listingの画像枚数上限を超えています。');
            }
            $image = $this->process($file, $listing->id, $actor->id, 'LISTING', $listing->images()->max('sort_order') + 1);
            $this->audit->record(AuditAction::MarketImageUpload, 'RECIPE_MARKET_IMAGE', $image->id, [], $image->only(['recipe_market_listing_id', 'image_role', 'public_identifier', 'status', 'mime', 'size', 'width', 'height', 'sha256']), [], $actor);

            return $image;
        });
    }

    public function uploadProfile(UploadedFile $file, User $actor): RecipeMarketImage
    {
        return DB::transaction(function () use ($file, $actor): RecipeMarketImage {
            $image = $this->process($file, null, $actor->id, 'PROFILE', 0);
            $profile = RecipeMarketProfile::query()->firstOrCreate(['user_id' => $actor->id], ['display_name' => $actor->display_name, 'status' => 'ACTIVE']);
            $profile->update(['icon_identifier' => $image->public_identifier]);
            $this->audit->record(AuditAction::MarketImageUpload, 'RECIPE_MARKET_IMAGE', $image->id, [], ['image_role' => 'PROFILE', 'public_identifier' => $image->public_identifier, 'status' => $image->status], [], $actor);

            return $image;
        });
    }

    public function listingImages(RecipeMarketListing $listing, User $actor)
    {
        if (! $this->canManage($listing, $actor) && ! $actor->hasRole('REVIEWER')) {
            abort(403);
        }

        return $listing->images()->where('image_role', 'LISTING')->orderBy('sort_order')->get();
    }

    public function update(RecipeMarketImage $image, array $data, User $actor): RecipeMarketImage
    {
        return DB::transaction(function () use ($image, $data, $actor): RecipeMarketImage {
            $image = RecipeMarketImage::query()->with('listing')->lockForUpdate()->findOrFail($image->id);
            if (! $image->listing || ! $this->canManage($image->listing, $actor)) {
                abort(404);
            }
            if ($image->status !== 'READY' || in_array($image->listing->status, ['PUBLIC', 'LINK', 'SUSPENDED', 'ARCHIVED'], true)) {
                throw new RecipeStateException('画像を変更できない状態です。');
            }
            if (($data['is_primary'] ?? false) === true) {
                $image->listing->images()->where('id', '!=', $image->id)->where('image_role', 'LISTING')->update(['is_primary' => false]);
            }
            $image->update(array_intersect_key($data, array_flip(['sort_order', 'is_primary'])));
            $this->audit->record(AuditAction::MarketImageUpdate, 'RECIPE_MARKET_IMAGE', $image->id, [], $image->only(['sort_order', 'is_primary']), [], $actor);

            return $image->fresh();
        });
    }

    public function revoke(RecipeMarketImage $image, User $actor): RecipeMarketImage
    {
        return DB::transaction(function () use ($image, $actor): RecipeMarketImage {
            $image = RecipeMarketImage::query()->with('listing')->lockForUpdate()->findOrFail($image->id);
            if ($image->listing && ! $this->canManage($image->listing, $actor)) {
                abort(404);
            }
            if ($image->user_id !== $actor->id && ! $actor->hasAnyRole(['ADMIN', 'OWNER'])) {
                abort(403);
            }
            $image->update(['status' => 'REVOKED', 'revoked_at' => now()]);
            $this->audit->record(AuditAction::MarketImageDelete, 'RECIPE_MARKET_IMAGE', $image->id, [], ['status' => 'REVOKED'], [], $actor);

            return $image->fresh();
        });
    }

    public function issueUrl(RecipeMarketImage $image, string $variant): string
    {
        $image = RecipeMarketImage::query()->with(['listing.owner.marketProfile', 'user.marketProfile'])->findOrFail($image->id);
        $owner = $image->listing?->owner ?? $image->user;
        $published = $image->image_role === 'PROFILE' || ($image->listing && in_array($image->listing->status, ['PUBLIC', 'LINK'], true));
        if ($image->status !== 'READY' || ! $published || $owner?->status?->value !== 'ACTIVE' || in_array($owner->marketProfile?->status, ['SUSPENDED', 'DISABLED', 'DELETED', 'WITHDRAWN'], true) || ! in_array($variant, ['display', 'thumbnail'], true)) {
            abort(404);
        }

        return URL::temporarySignedRoute('recipe-market.image.file', now()->addMinutes(5), ['image' => $image->id, 'variant' => $variant]);
    }

    public function stream(RecipeMarketImage $image, string $variant)
    {
        $image = RecipeMarketImage::query()->with(['listing.owner.marketProfile', 'user.marketProfile'])->findOrFail($image->id);
        $owner = $image->listing?->owner ?? $image->user;
        $published = $image->image_role === 'PROFILE' || ($image->listing && in_array($image->listing->status, ['PUBLIC', 'LINK'], true));
        if ($image->status !== 'READY' || ! $published || $owner?->status?->value !== 'ACTIVE' || in_array($owner->marketProfile?->status, ['SUSPENDED', 'DISABLED', 'DELETED', 'WITHDRAWN'], true)) {
            abort(404);
        }
        $key = $variant === 'thumbnail' ? $image->thumbnail_storage_key : ($variant === 'display' ? $image->storage_key : null);
        if (! $key || ! Storage::disk(self::DISK)->exists($key)) {
            abort(404);
        }

        return response(Storage::disk(self::DISK)->get($key), 200, ['Content-Type' => $image->mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline']);
    }

    private function process(UploadedFile $file, ?int $listingId, int $userId, string $role, int $sort): RecipeMarketImage
    {
        if ($file->getError() !== UPLOAD_ERR_OK || $file->getSize() === false || $file->getSize() > self::MAX_BYTES) {
            throw new RecipeStateException('画像サイズまたはアップロード状態が不正です。');
        }
        $mime = $file->getMimeType();
        if (! isset(self::ALLOWED_MIME[$mime])) {
            throw new RecipeStateException('許可されていない画像形式です。');
        }
        $bytes = file_get_contents($file->getRealPath());
        $source = $bytes === false ? false : @imagecreatefromstring($bytes);
        if (! $source) {
            throw new RecipeStateException('画像の実体を検証できません。');
        }
        $width = imagesx($source);
        $height = imagesy($source);
        if ($width < 1 || $height < 1 || max($width, $height) > self::MAX_DIMENSION || ($width * $height) > 16777216 || max($width, $height) / min($width, $height) > 20) {
            imagedestroy($source);
            throw new RecipeStateException('画像の寸法が許可範囲外です。');
        }
        $extension = self::ALLOWED_MIME[$mime];
        $display = $this->encode($source, $width, $height, $extension);
        $thumbnail = $this->encode($source, min(800, $width), min(800, $height), $extension);
        imagedestroy($source);
        $id = (string) Str::uuid();
        $key = "market/{$role}/{$id}.{$extension}";
        $thumbKey = "market/{$role}/{$id}-thumb.{$extension}";
        Storage::disk(self::DISK)->put($key, $display);
        Storage::disk(self::DISK)->put($thumbKey, $thumbnail);

        return RecipeMarketImage::query()->create(['recipe_market_listing_id' => $listingId, 'user_id' => $userId, 'image_role' => $role, 'storage_key' => $key, 'thumbnail_storage_key' => $thumbKey, 'public_identifier' => $id, 'status' => 'READY', 'original_mime' => $mime, 'mime' => $mime, 'original_size' => $file->getSize(), 'size' => strlen($display), 'width' => $width, 'height' => $height, 'sha256' => hash('sha256', $display), 'sort_order' => $sort, 'is_primary' => $sort === 0, 'uploaded_at' => now(), 'processed_at' => now()]);
    }

    private function encode($source, int $width, int $height, string $extension): string
    {
        $canvas = imagecreatetruecolor($width, $height);
        if ($extension !== 'jpg') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        }
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        ob_start();
        $extension === 'jpg' ? imagejpeg($canvas, null, 88) : ($extension === 'webp' ? imagewebp($canvas, null, 88) : imagepng($canvas, null, 6));
        $result = ob_get_clean();
        imagedestroy($canvas);
        if (! is_string($result) || $result === '') {
            throw new RecipeStateException('画像の正規化に失敗しました。');
        }

        return $result;
    }

    private function canManage(RecipeMarketListing $listing, User $actor): bool
    {
        return $listing->owner_user_id === $actor->id || $actor->hasAnyRole(['ADMIN', 'OWNER']);
    }

    private function assertOwner(RecipeMarketListing $listing, User $actor): void
    {
        if (! $this->canManage($listing, $actor)) {
            abort(403);
        }
    }
}
