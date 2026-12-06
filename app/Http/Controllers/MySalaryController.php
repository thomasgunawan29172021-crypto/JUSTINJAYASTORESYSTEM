<?php

namespace App\Http\Controllers;

use App\Models\PayrollPublication;
use App\Models\PayrollPublicationNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MySalaryController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $sort = $request->validate([
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
        ])['sort'] ?? 'newest';
        $publications = $this->ownedPublications($user)
            ->orderBy('period', $sort === 'oldest' ? 'asc' : 'desc')
            ->paginate(12)
            ->withQueryString();
        $expectedPeriod = now()->subMonthNoOverflow()->format('Y-m');
        $expectedPublished = $this->ownedPublications($user)
            ->where('period', $expectedPeriod)
            ->exists();
        $unreadCount = PayrollPublicationNotification::where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return view('my-salary.index', compact(
            'publications',
            'expectedPeriod',
            'expectedPublished',
            'unreadCount',
            'sort',
        ));
    }

    public function show(Request $request, PayrollPublication $publication)
    {
        $this->ensureOwned($publication, $request->user());
        $this->markRead($publication, $request->user());

        return view('my-salary.show', compact('publication'));
    }

    public function print(Request $request, PayrollPublication $publication)
    {
        $this->ensureOwned($publication, $request->user());
        $this->markRead($publication, $request->user());

        return view('my-salary.print', compact('publication'));
    }

    private function ownedPublications(User $user): Builder
    {
        return PayrollPublication::query()->whereNull('revoked_at')->where(function (Builder $query) use ($user) {
            $query->where('user_id', $user->id);
            if ($user->payroll_uuid) {
                $query->orWhere('account_uuid', $user->payroll_uuid);
            }
        });
    }

    private function ensureOwned(PayrollPublication $publication, User $user): void
    {
        abort_if($publication->revoked_at, 404, 'Slip gaji ini telah ditarik.');
        abort_unless(
            (int) $publication->user_id === (int) $user->id
                || ($user->payroll_uuid && $publication->account_uuid === $user->payroll_uuid),
            403,
            'Slip gaji ini bukan milik akun Anda.'
        );
    }

    private function markRead(PayrollPublication $publication, User $user): void
    {
        PayrollPublicationNotification::where('payroll_publication_id', $publication->id)
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);
    }
}
