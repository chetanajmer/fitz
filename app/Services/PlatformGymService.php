<?php

namespace App\Services;

use App\Enums\GymStatus;
use App\Models\Gym;
use App\Models\Member;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PlatformGymService
{
    public function changeStatus(Gym $gym, GymStatus $status, ?string $reason = null): Gym
    {
        $gym->status = $status;
        $gym->is_active = $status === GymStatus::Active;
        $gym->status_changed_at = now();
        $gym->status_reason = $status === GymStatus::Active ? null : $reason;
        $gym->save();

        return $gym;
    }

    /**
     * Permanently delete a member (super admin only): the member and everything tied to them (memberships,
     * payments, attendance, progress…) through the database cascades, their app sessions, their member
     * portal login and their photos. Cannot be undone.
     */
    public function deleteMember(Member $member): void
    {
        $gymId = $member->gym_id;
        $memberId = $member->id;
        $photo = $member->photo_path;

        DB::transaction(function () use ($member) {
            $member->tokens()->delete();
            $portalLogin = $member->user;
            $member->forceDelete();

            if ($portalLogin?->isMember()) {
                $portalLogin->tokens()->delete();
                $portalLogin->delete();
            }
        });

        if ($photo) {
            Storage::disk('public')->delete($photo);
        }
        Storage::disk(BodyProgressService::DISK)->deleteDirectory("progress-photos/{$gymId}/{$memberId}");
    }

    /**
     * Permanently delete a gym (super admin only): every member, staff and member portal account, all gym data
     * (plans, payments, attendance, invoices…) through the database cascades, app sessions and uploaded files.
     * Cannot be undone.
     */
    public function deleteGym(Gym $gym): void
    {
        $gymId = $gym->id;

        DB::transaction(function () use ($gym) {
            $memberIds = Member::withTrashed()->forGym($gym)->pluck('id');
            PersonalAccessToken::where('tokenable_type', (new Member)->getMorphClass())->whereIn('tokenable_id', $memberIds)->delete();

            User::where('gym_id', $gym->id)->get()
                ->reject(fn (User $user) => $user->isSuperAdmin())
                ->each(function (User $user) {
                    $user->tokens()->delete();
                    $user->delete();
                });

            $gym->delete();
        });

        Storage::disk('public')->deleteDirectory("gyms/{$gymId}");
        Storage::disk(BodyProgressService::DISK)->deleteDirectory("progress-photos/{$gymId}");
    }
}
