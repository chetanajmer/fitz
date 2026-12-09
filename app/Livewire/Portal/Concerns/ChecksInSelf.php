<?php

namespace App\Livewire\Portal\Concerns;

use App\Models\Member;
use App\Services\AttendanceService;
use App\Services\StreakService;
use Illuminate\Support\Facades\Auth;

/**
 * Member portal: the signed-in member checks themself in and out (when the gym allows it).
 * $scanned is what their camera read from the gym's check-in QR.
 */
trait ChecksInSelf
{
    public function checkIn(string $scanned, AttendanceService $attendance): void
    {
        if ($this->scannedDeskQr($scanned, $attendance)) {
            return;
        }

        $attendance->verifyGymCode($this->portalMember(), $scanned);
        $record = $attendance->selfCheckIn($this->portalMember());
        $streak = app(StreakService::class)->summary($this->portalMember());
        $this->dispatch('streak-grew', count: $streak['current_streak'], milestone: in_array($streak['current_streak'], $streak['milestones'], true));
        $this->dispatch('notify', message: 'Checked in at '.$record->check_in_at->format('h:i A').'. Have a great workout!');
    }

    public function checkOut(string $scanned, AttendanceService $attendance): void
    {
        if ($this->scannedDeskQr($scanned, $attendance)) {
            return;
        }

        $attendance->verifyGymCode($this->portalMember(), $scanned);
        $record = $attendance->selfCheckOut($this->portalMember());
        $this->dispatch('notify', message: 'Checked out at '.$record->check_out_at->format('h:i A').' ('.$record->durationLabel().').');
    }

    /**
     * The gym's desk QR (/register/{token}, shown on the staff QR Codes page) also checks a member in, and out
     * on the next scan. Returns false when the scanned text is not a desk QR, so the check-in code path runs.
     */
    protected function scannedDeskQr(string $scanned, AttendanceService $attendance): bool
    {
        if (! preg_match('#/register/([A-Za-z0-9]{20,64})(?:[/?\#]|$)#', trim($scanned), $matches)) {
            return false;
        }

        $result = $attendance->handleDeskQrScan($this->portalMember(), $matches[1]);
        $record = $result['attendance'];

        if ($result['action'] === 'checked_in') {
            $streak = app(StreakService::class)->summary($this->portalMember());
            $this->dispatch('streak-grew', count: $streak['current_streak'], milestone: in_array($streak['current_streak'], $streak['milestones'], true));
        }

        $this->dispatch('notify', message: $result['action'] === 'checked_in'
            ? 'Checked in at '.$record->check_in_at->format('h:i A').'. Have a great workout!'
            : 'Checked out at '.$record->check_out_at->format('h:i A').' ('.$record->durationLabel().').');

        return true;
    }

    /** The signed-in member's own profile — never taken from request input. */
    protected function portalMember(): Member
    {
        $member = Auth::user()->memberProfile()->with(['trainer', 'gym'])->first();

        abort_unless($member, 403, 'No member profile is linked to this account.');

        return $member;
    }
}
