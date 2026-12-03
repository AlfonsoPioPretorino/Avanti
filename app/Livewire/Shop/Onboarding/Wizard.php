<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Onboarding;

use App\Actions\Hours\SaveOpeningHours;
use App\Actions\Onboarding\PublishShop;
use App\Actions\Onboarding\UnpublishShop;
use App\Actions\Service\CreateService;
use App\Actions\Service\DeleteService;
use App\Actions\Shop\ShopProfileRules;
use App\Actions\Shop\UpdateAccentColor;
use App\Actions\Shop\UpdateBookingSettings;
use App\Actions\Shop\UpdateShopImage;
use App\Actions\Shop\UpdateShopProfile;
use App\Actions\Staff\CreateStaffWithoutLogin;
use App\Actions\Staff\InviteStaffMember;
use App\Domain\Branding\AccentColor;
use App\Domain\Hours\EffectiveSchedule;
use App\Domain\Hours\TimeRange;
use App\Domain\Hours\WeeklySchedule;
use App\Domain\Media\ImageProcessor;
use App\Domain\Media\ImageVariant;
use App\Domain\Onboarding\OnboardingChecklist;
use App\Domain\Shop\PublicUrl;
use App\Livewire\Shop\Hours\Concerns\EditsWeeklySchedule;
use App\Models\Category;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Onboarding wizard (/gestione/{shop}/configurazione?passo=N, owners only).
 *
 * Each step validates and saves through the same Actions used by the settings, hours, services and
 * staff pages; nothing here writes models directly. Progress is not stored: OnboardingChecklist derives
 * it from the shop's data. Every action re-authorises (Livewire actions are separate requests).
 */
#[Layout('components.layouts.shop')]
class Wizard extends Component
{
    use EditsWeeklySchedule;
    use WithFileUploads;

    /** Step number => key (also the translation key under onboarding.steps). */
    public const array STEPS = [
        1 => 'basics',
        2 => 'address',
        3 => 'hours',
        4 => 'services',
        5 => 'staff',
        6 => 'booking',
        7 => 'branding',
        8 => 'publish',
    ];

    /** Steps that can be skipped with "Salta". */
    public const array SKIPPABLE = ['staff', 'branding'];

    #[Locked]
    public Shop $shop;

    #[Url(as: 'passo', history: true)]
    public int $step = 1;

    /** True right after publishing: shows the success screen. */
    public bool $justPublished = false;

    // Basics + address & contacts (UpdateShopProfile)
    public string $name = '';

    public string $category_id = '';

    public string $description = '';

    public string $address_line = '';

    public string $postal_code = '';

    public string $city = '';

    public string $province = '';

    public string $phone = '';

    public string $email = '';

    public string $website = '';

    // Services (CreateService)
    public string $serviceName = '';

    public int|string $serviceDuration = 30;

    public string $servicePrice = '';

    // Staff (InviteStaffMember / CreateStaffWithoutLogin)
    /** 'invite' | 'without_login' */
    public string $staffMode = 'invite';

    public string $staffEmail = '';

    public string $staffName = '';

    // Booking rules (UpdateBookingSettings)
    public bool $auto_confirm = true;

    public int|string|null $cancellation_notice_hours = null;

    public int|string|null $min_lead_time_minutes = null;

    public int|string|null $slot_interval_minutes = null;

    public int|string|null $booking_horizon_days = null;

    // Branding (UpdateShopImage / UpdateAccentColor)
    public ?TemporaryUploadedFile $logo = null;

    public ?TemporaryUploadedFile $cover = null;

    public string $accentColor = '';

    public function mount(Shop $shop): void
    {
        $this->authorize('update', $shop);

        $this->shop = $shop;
        $this->step = self::clampStep($this->step);

        $this->fillProfile();
        $this->fillBooking();
        $this->accentColor = (string) $shop->accent_color;
        $this->fillDays($shop->openingHours()->exists() ? EffectiveSchedule::forShop($shop) : self::suggestedHours());
    }

    // ── Navigation ──────────────────────────────────────────────────────────

    /** Saves the current step, then moves on. */
    public function next(): void
    {
        $this->authorizeOwner();

        match (self::STEPS[$this->step]) {
            'basics' => $this->saveBasics(),
            'address' => $this->saveAddress(),
            'hours' => $this->saveHours(),
            'services' => $this->ensureHasService(),
            'booking' => $this->saveBooking(),
            'branding' => $this->saveAccent(),
            default => null,
        };

        $this->moveTo($this->step + 1);
    }

    public function back(): void
    {
        $this->authorizeOwner();
        $this->moveTo($this->step - 1);
    }

    public function skip(): void
    {
        $this->authorizeOwner();

        abort_unless(in_array(self::STEPS[$this->step], self::SKIPPABLE, true), 422);

        $this->moveTo($this->step + 1);
    }

    public function goTo(int $step): void
    {
        $this->authorizeOwner();
        $this->moveTo($step);
    }

    // ── Services ────────────────────────────────────────────────────────────

    public function addService(CreateService $action): void
    {
        $this->authorizeOwner();
        $this->authorize('create', [Service::class, $this->shop]);
        $this->resetErrorBag();

        $input = [
            'name' => $this->serviceName,
            'duration_minutes' => $this->serviceDuration,
            'price' => $this->servicePrice,
            'is_active' => true,
            // "Owner is staff #1": new services are performed by the shop's bookable owners.
            'staff' => $this->shop->owners()->where('is_bookable', true)->pluck('id')->all(),
        ];

        $service = $this->withPrefixedErrors([
            'name' => 'serviceName',
            'duration_minutes' => 'serviceDuration',
            'price' => 'servicePrice',
        ], fn (): Service => $action->handle($this->shop, $input));

        $this->reset('serviceName', 'servicePrice');
        $this->serviceDuration = 30;
        $this->dispatch('toast', type: 'success', message: __('onboarding.services.added', ['name' => $service->name]));
    }

    public function removeService(int $serviceId, DeleteService $action): void
    {
        $this->authorizeOwner();

        $service = $this->shop->services()->findOrFail($serviceId);
        $this->authorize('delete', $service);

        $action->handle($service);
    }

    // ── Staff ───────────────────────────────────────────────────────────────

    public function addStaff(InviteStaffMember $invite, CreateStaffWithoutLogin $createWithoutLogin): void
    {
        $this->authorizeOwner();
        $this->authorize('create', [ShopMember::class, $this->shop]);
        $this->resetErrorBag();

        if ($this->staffMode === 'without_login') {
            $member = $this->withPrefixedErrors(['display_name' => 'staffName'],
                fn (): ShopMember => $createWithoutLogin->handle($this->shop, ['display_name' => $this->staffName]));
            $message = __('staff.toast.created_without_login', ['name' => $member->display_name]);
        } else {
            /** @var User $user */
            $user = auth()->user();
            $member = $this->withPrefixedErrors(['display_name' => 'staffName', 'email' => 'staffEmail'],
                fn (): ShopMember => $invite->handle($this->shop, $user, ['email' => $this->staffEmail, 'display_name' => $this->staffName]));
            $message = __('staff.toast.invited', ['email' => $member->getAttribute('invited_email')]);
        }

        $this->reset('staffEmail', 'staffName');
        $this->dispatch('toast', type: 'success', message: $message);
    }

    // ── Branding ────────────────────────────────────────────────────────────

    public function updatedLogo(): void
    {
        $this->storeImage('logo', ImageVariant::Logo, __('settings.branding.logo_saved'));
    }

    public function updatedCover(): void
    {
        $this->storeImage('cover', ImageVariant::Cover, __('settings.branding.cover_saved'));
    }

    public function removeLogo(UpdateShopImage $action): void
    {
        $this->authorizeOwner();
        $action->handle($this->shop, ImageVariant::Logo, null);
    }

    public function removeCover(UpdateShopImage $action): void
    {
        $this->authorizeOwner();
        $action->handle($this->shop, ImageVariant::Cover, null);
    }

    // ── Publish ─────────────────────────────────────────────────────────────

    public function publish(PublishShop $action): void
    {
        $this->authorizeOwner();

        /** @var User $user */
        $user = auth()->user();
        $action->handle($user, $this->shop);

        $this->justPublished = true;
        $this->step = count(self::STEPS);
    }

    public function unpublish(UnpublishShop $action): void
    {
        $this->authorizeOwner();

        /** @var User $user */
        $user = auth()->user();
        $action->handle($user, $this->shop);

        $this->justPublished = false;
        $this->dispatch('toast', type: 'success', message: __('onboarding.publish.unpublished'));
    }

    public function render(): View
    {
        $this->shop->refresh();
        $key = self::STEPS[$this->step];
        $images = app(ImageProcessor::class);
        $accent = AccentColor::normalise($this->accentColor);

        return view('livewire.shop.onboarding.wizard', [
            'steps' => self::STEPS,
            'stepKey' => $key,
            'skippable' => in_array($key, self::SKIPPABLE, true),
            'checklist' => OnboardingChecklist::for($this->shop),
            'categories' => $key === 'basics' ? Category::query()->ordered()->pluck('name', 'id')->all() : [],
            'services' => $key === 'services' ? $this->shop->services()->where('is_active', true)->orderBy('sort_order')->get() : collect(),
            'members' => $key === 'staff' ? $this->shop->members()->with('user')->orderBy('sort_order')->get() : collect(),
            'slotIntervals' => UpdateBookingSettings::SLOT_INTERVALS,
            'logoUrl' => $images->url($this->shop->getAttribute('logo_path')),
            'coverUrl' => $images->url($this->shop->getAttribute('cover_path')),
            'accentPreview' => AccentColor::effective($accent),
            'accentPicker' => $accent ?? AccentColor::FALLBACK,
            'publicUrl' => PublicUrl::for($this->shop),
        ])->layoutData([
            'title' => __('onboarding.wizard.title'),
            'shopName' => $this->shop->name,
        ]);
    }

    // ── Step savers ─────────────────────────────────────────────────────────

    private function saveBasics(): void
    {
        $this->validate(ShopProfileRules::rules(only: ShopProfileRules::BASICS), ShopProfileRules::messages());

        $this->saveProfile(['name' => $this->name, 'category_id' => $this->category_id, 'description' => $this->description]);
    }

    private function saveAddress(): void
    {
        $this->province = strtoupper(trim($this->province));
        $this->postal_code = trim($this->postal_code);
        $this->website = UpdateShopProfile::normaliseWebsite($this->website) ?? '';

        // Same rules as the profile settings page, but the address is required to publish.
        $this->validate(ShopProfileRules::rules(requireAddress: true, only: ShopProfileRules::ADDRESS), ShopProfileRules::messages());

        $this->saveProfile([
            'address_line' => $this->address_line,
            'postal_code' => $this->postal_code,
            'city' => $this->city,
            'province' => $this->province,
            'phone' => $this->phone,
            'email' => $this->email,
            'website' => $this->website,
        ]);
    }

    /**
     * UpdateShopProfile saves the whole profile: the fields of the other step come from the database,
     * never from (possibly unvalidated) form state.
     *
     * @param  array<string, string>  $changes
     */
    private function saveProfile(array $changes): void
    {
        $stored = [];

        foreach (['name', 'category_id', 'description', 'address_line', 'postal_code', 'city', 'province', 'phone', 'email', 'website'] as $field) {
            $stored[$field] = $this->shop->getAttribute($field);
        }

        /** @var array{name: string, category_id: int|string, description?: string|null, address_line?: string|null, postal_code?: string|null, city?: string|null, province?: string|null, phone?: string|null, email?: string|null, website?: string|null} $data */
        $data = array_replace($stored, $changes);

        app(UpdateShopProfile::class)->handle($this->shop, $data);

        $this->fillProfile();
    }

    private function saveHours(): void
    {
        $schedule = $this->validatedSchedule();

        if ($schedule->isEmpty()) {
            throw ValidationException::withMessages(['days' => __('onboarding.hours.required')]);
        }

        app(SaveOpeningHours::class)->handle($this->shop, $schedule);

        $this->fillDays(EffectiveSchedule::forShop($this->shop));
    }

    private function ensureHasService(): void
    {
        if (! $this->shop->services()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['serviceName' => __('onboarding.services.required')]);
        }
    }

    private function saveBooking(): void
    {
        $data = $this->validate([
            'auto_confirm' => ['boolean'],
            'cancellation_notice_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'min_lead_time_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'slot_interval_minutes' => ['required', 'integer', Rule::in(UpdateBookingSettings::SLOT_INTERVALS)],
            'booking_horizon_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        app(UpdateBookingSettings::class)->handle($this->shop, $data);

        $this->fillBooking();
    }

    private function saveAccent(): void
    {
        $this->accentColor = trim($this->accentColor);
        $this->validate(['accentColor' => ['nullable', 'regex:/^#?[0-9A-Fa-f]{6}$/']]);

        $current = (string) $this->shop->getAttribute('accent_color');

        if (AccentColor::normalise($this->accentColor) !== AccentColor::normalise($current)) {
            app(UpdateAccentColor::class)->handle($this->shop, $this->accentColor === '' ? null : $this->accentColor);
        }

        $this->accentColor = (string) $this->shop->getAttribute('accent_color');
    }

    private function storeImage(string $property, ImageVariant $variant, string $message): void
    {
        $this->authorizeOwner();

        $this->validate([$property => ['required', ...ImageProcessor::uploadRules()]]);

        /** @var TemporaryUploadedFile $file */
        $file = $this->{$property};

        try {
            app(UpdateShopImage::class)->handle($this->shop, $variant, $file);
        } finally {
            $this->{$property} = null;
        }

        $this->dispatch('toast', type: 'success', message: $message);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    protected function authorizeScheduleEdit(): void
    {
        $this->authorizeOwner();
    }

    private function authorizeOwner(): void
    {
        $this->authorize('update', $this->shop);
    }

    private function moveTo(int $step): void
    {
        $this->step = self::clampStep($step);
        $this->justPublished = false;
        $this->resetErrorBag();
    }

    private static function clampStep(int $step): int
    {
        return max(1, min(count(self::STEPS), $step));
    }

    /**
     * Runs an action that validates its own input and renames the error keys to this form's fields.
     *
     * @template T
     *
     * @param  array<string, string>  $map  action key => component property
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws ValidationException
     */
    private function withPrefixedErrors(array $map, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $e) {
            $messages = [];

            foreach ($e->errors() as $key => $errors) {
                $messages[$map[$key] ?? $key] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    private function fillProfile(): void
    {
        $this->name = $this->shop->name;
        $this->category_id = (string) $this->shop->category_id;

        foreach (['description', 'address_line', 'postal_code', 'city', 'province', 'phone', 'email', 'website'] as $field) {
            $this->{$field} = (string) $this->shop->getAttribute($field);
        }
    }

    private function fillBooking(): void
    {
        $settings = $this->shop->booking_settings;

        $this->auto_confirm = $settings->autoConfirm;
        $this->cancellation_notice_hours = $settings->cancellationNoticeHours;
        $this->min_lead_time_minutes = $settings->minLeadTimeMinutes;
        $this->slot_interval_minutes = $settings->slotIntervalMinutes;
        $this->booking_horizon_days = $settings->bookingHorizonDays;
    }

    /** Pre-filled (not saved) week for a new shop: Mon–Fri 09:00–13:00 and 15:00–19:00, Sat morning. */
    private static function suggestedHours(): WeeklySchedule
    {
        $day = [TimeRange::fromStrings('09:00', '13:00'), TimeRange::fromStrings('15:00', '19:00')];

        return new WeeklySchedule([1 => $day, 2 => $day, 3 => $day, 4 => $day, 5 => $day, 6 => [TimeRange::fromStrings('09:00', '13:00')]]);
    }
}
