<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\ConsentType;
use App\Enums\ShopRole;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Models\AuditLog;
use App\Models\ShopMember;
use App\Models\User;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class UserInfolist
{
    /** Audit rows shown on the page (about the user and by the user). */
    public const int AUDIT_LIMIT = 10;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('admin.users.sections.profile'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('first_name')->label(__('admin.users.fields.first_name')),
                        TextEntry::make('last_name')->label(__('admin.users.fields.last_name'))->placeholder('—'),
                        TextEntry::make('email')->label(__('admin.users.fields.email'))->copyable(),
                        TextEntry::make('phone')->label(__('admin.users.fields.phone'))->placeholder('—'),
                        TextEntry::make('locale')->label(__('admin.users.fields.locale')),
                        IconEntry::make('notify_reminders')->label(__('admin.users.fields.notify_reminders'))->boolean(),
                        TextEntry::make('customer_profiles_count')
                            ->label(__('admin.users.fields.customer_profiles'))
                            ->helperText(__('admin.users.fields.customer_profiles_help')),
                    ]),
                Section::make(__('admin.users.sections.status'))
                    ->columns(3)
                    ->schema([
                        IconEntry::make('is_super_admin')->label(__('admin.users.fields.is_super_admin'))->boolean(),
                        TextEntry::make('email_verified_at')
                            ->label(__('admin.users.fields.email_verified_at'))
                            ->formatStateUsing(fn (?CarbonInterface $state): string => self::dateTime($state))
                            ->placeholder(__('admin.users.not_verified')),
                        TextEntry::make('created_at')
                            ->label(__('admin.users.fields.created_at'))
                            ->formatStateUsing(fn (?CarbonInterface $state): string => self::dateTime($state)),
                        TextEntry::make('blocked_at')
                            ->label(__('admin.users.fields.blocked_at'))
                            ->formatStateUsing(fn (?CarbonInterface $state): string => self::dateTime($state))
                            ->badge()
                            ->color('danger')
                            ->placeholder('—'),
                        TextEntry::make('deleted_at')
                            ->label(__('admin.users.fields.deleted_at'))
                            ->formatStateUsing(fn (?CarbonInterface $state): string => self::dateTime($state))
                            ->visible(fn (User $record): bool => $record->trashed()),
                    ]),
                Section::make(__('admin.users.sections.memberships'))
                    ->schema([
                        RepeatableEntry::make('memberships')
                            ->hiddenLabel()
                            ->placeholder(__('admin.users.no_memberships'))
                            ->columns(3)
                            ->schema([
                                TextEntry::make('shop_name')
                                    ->label(__('admin.users.fields.shop'))
                                    ->state(fn (ShopMember $record): string => $record->shop === null ? '—' : $record->shop->name)
                                    ->url(fn (ShopMember $record): ?string => $record->shop === null ? null : route('filament.admin.resources.shops.view', ['record' => $record->shop])),
                                TextEntry::make('role')
                                    ->label(__('admin.users.fields.role'))
                                    ->badge()
                                    ->formatStateUsing(fn (ShopRole $state): string => $state->label()),
                                IconEntry::make('is_active')->label(__('admin.users.fields.member_active'))->boolean(),
                            ]),
                    ]),
                Section::make(__('admin.users.sections.consents'))
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('consents')
                            ->hiddenLabel()
                            ->placeholder(__('admin.users.no_consents'))
                            ->columns(4)
                            ->schema([
                                TextEntry::make('type')
                                    ->label(__('admin.users.fields.consent_type'))
                                    ->formatStateUsing(fn (ConsentType $state): string => $state->label()),
                                IconEntry::make('granted')->label(__('admin.users.fields.consent_granted'))->boolean(),
                                TextEntry::make('document_version')->label(__('admin.users.fields.consent_version'))->placeholder('—'),
                                TextEntry::make('created_at')
                                    ->label(__('admin.users.fields.consent_date'))
                                    ->formatStateUsing(fn (?CarbonInterface $state): string => self::dateTime($state)),
                            ]),
                    ]),
                Section::make(__('admin.users.sections.audit'))
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('recent_audit')
                            ->hiddenLabel()
                            ->state(fn (User $record): Collection => self::recentAudit($record))
                            ->placeholder(__('admin.users.no_audit'))
                            ->columns(4)
                            ->schema([
                                TextEntry::make('created_at')
                                    ->label(__('admin.users.fields.audit_date'))
                                    ->formatStateUsing(fn (?CarbonInterface $state): string => self::dateTime($state))
                                    ->url(fn (AuditLog $record): string => AuditLogResource::getUrl('view', ['record' => $record])),
                                TextEntry::make('action')
                                    ->label(__('admin.users.fields.audit_action'))
                                    ->formatStateUsing(fn (?string $state): string => AuditLogResource::actionLabel($state))
                                    ->badge(),
                                TextEntry::make('actor.email')
                                    ->label(__('admin.users.fields.audit_actor'))
                                    ->placeholder(__('admin.audit.system_actor')),
                                TextEntry::make('audit_role')
                                    ->label(__('admin.users.fields.audit_role'))
                                    ->state(fn (AuditLog $record): string => $record->subject_type === (new User)->getMorphClass() && (int) $record->subject_id === (int) $record->getAttribute('viewed_user_id')
                                        ? __('admin.users.audit_role.subject')
                                        : __('admin.users.audit_role.actor')),
                            ]),
                    ]),
            ]);
    }

    /**
     * Latest audit rows about the user (subject) or performed by them (actor).
     *
     * @return Collection<int, AuditLog>
     */
    public static function recentAudit(User $user): Collection
    {
        return AuditLog::query()
            ->with('actor')
            ->select('audit_logs.*')
            ->selectRaw('? as viewed_user_id', [$user->getKey()])
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $subject) => $subject->where('subject_type', $user->getMorphClass())->where('subject_id', $user->getKey()))
                ->orWhere('actor_user_id', $user->getKey()))
            ->latest('id')
            ->limit(self::AUDIT_LIMIT)
            ->get();
    }

    private static function dateTime(?CarbonInterface $at): string
    {
        return $at === null ? '' : DateFormat::dateTime($at);
    }
}
