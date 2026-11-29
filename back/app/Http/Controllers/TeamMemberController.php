<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\TeamMember;
use App\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamMemberController extends Controller
{
    /**
     * Get authenticated owner ID with per-store admin role check.
     */
    protected function getAuthorizedOwnerId(Request $request): int
    {
        $actor = $this->resolveActor($request);

        if ($request->user('web')) {
            $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');
            if ((bool) $actor->is_super_admin && $currentBusinessId) {
                $currentBiz = Business::find($currentBusinessId);
                if ($currentBiz) {
                    return $currentBiz->user_id;
                }
            }

            return $actor->id;
        }

        /** @var TeamMember $actor */
        $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');
        $isAdminInCurrentStore = $currentBusinessId
            ? $actor->hasBusinessRole((int) $currentBusinessId, ['admin'])
            : ($actor->is_active && $actor->businesses()->wherePivot('role', 'admin')->exists());

        if (! $isAdminInCurrentStore) {
            abort(403, 'غير مصرح لك بإدارة فريق العمل. الصلاحية متاحة للمسؤولين فقط.');
        }

        return $actor->user_id;
    }

    /**
     * Determine whether a team member holds an admin role in any assigned store or legacy column.
     */
    protected function memberHasAnyAdminRole(TeamMember $teamMember): bool
    {
        if ($teamMember->businesses()->wherePivot('role', 'admin')->exists()) {
            return true;
        }

        return $teamMember->role === 'admin' && ! $teamMember->businesses()->exists();
    }

    /**
     * Normalize incoming store role assignments from either `assignments` or legacy `business_ids` + `role`.
     *
     * @return array<int, array{role: string}>
     */
    protected function normalizeSyncData(array $validated): array
    {
        $syncData = [];

        if (! empty($validated['assignments'])) {
            foreach ($validated['assignments'] as $assignment) {
                $syncData[(int) $assignment['business_id']] = ['role' => $assignment['role']];
            }

            return $syncData;
        }

        $role = $validated['role'] ?? 'agent';
        foreach ($validated['business_ids'] as $businessId) {
            $syncData[(int) $businessId] = ['role' => $role];
        }

        return $syncData;
    }

    /**
     * Resolve primary fallback role for the legacy `team_members.role` column.
     *
     * @param  array<int, array{role: string}>  $syncData
     */
    protected function resolvePrimaryRole(array $syncData): string
    {
        $roles = collect($syncData)->pluck('role');
        if ($roles->contains('admin')) {
            return 'admin';
        }
        if ($roles->contains('supervisor')) {
            return 'supervisor';
        }

        return $roles->first() ?? 'agent';
    }

    /**
     * Display a listing of team members.
     */
    public function index(Request $request): Response
    {
        $ownerId = $this->getAuthorizedOwnerId($request);
        $actingTeamMember = $request->user('team');

        $businesses = $actingTeamMember
            ? $actingTeamMember->businesses()
                ->wherePivot('role', 'admin')
                ->select(['businesses.id', 'businesses.name'])
                ->get()
            : Business::where('user_id', $ownerId)
                ->select(['id', 'name'])
                ->get();

        $query = TeamMember::where('user_id', $ownerId)
            ->with(['businesses:id,name']);

        if ($request->filled('role') || $request->filled('business_id')) {
            $filterRole = $request->input('role');
            $filterBusinessId = $request->input('business_id');

            $query->whereHas('businesses', function ($bQ) use ($filterRole, $filterBusinessId) {
                if ($filterBusinessId) {
                    $bQ->where('businesses.id', $filterBusinessId);
                }
                if ($filterRole) {
                    $bQ->where('business_team_member.role', $filterRole);
                }
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $members = $query->latest()->get();

        $allMembers = TeamMember::where('user_id', $ownerId)->with('businesses:id,name')->get();
        $currentBusinessId = app(TenantContext::class)->id() ?? session('current_business_id');

        $effectiveRoles = $allMembers->map(function (TeamMember $member) use ($currentBusinessId) {
            if ($currentBusinessId && ($pivotRole = $member->roleForBusiness((int) $currentBusinessId))) {
                return $pivotRole;
            }

            return $member->businesses->first()?->pivot?->role ?? $member->role;
        });

        $stats = [
            'total' => $allMembers->count(),
            'admins' => $effectiveRoles->filter(fn (string $r) => $r === 'admin')->count(),
            'supervisors' => $effectiveRoles->filter(fn (string $r) => $r === 'supervisor')->count(),
            'agents' => $effectiveRoles->filter(fn (string $r) => $r === 'agent')->count(),
            'active' => $allMembers->where('is_active', true)->count(),
        ];

        return Inertia::render('Team/Index', [
            'members' => $members,
            'businesses' => $businesses,
            'stats' => $stats,
            'filters' => $request->only(['search', 'role', 'business_id']),
        ]);
    }

    /**
     * Store a newly created team member.
     */
    public function store(Request $request): RedirectResponse
    {
        $ownerId = $this->getAuthorizedOwnerId($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:team_members,email',
                'unique:users,email',
            ],
            'password' => ['required', 'string', 'min:8'],
            'assignments' => ['required_without:business_ids', 'array', 'min:1'],
            'assignments.*.business_id' => ['required_with:assignments', 'integer', 'exists:businesses,id'],
            'assignments.*.role' => ['required_with:assignments', 'in:admin,supervisor,agent'],
            'role' => ['required_without:assignments', 'nullable', 'in:admin,supervisor,agent'],
            'business_ids' => ['required_without:assignments', 'array', 'min:1'],
            'business_ids.*' => ['integer', 'exists:businesses,id'],
        ], [
            'email.unique' => 'البريد الإلكتروني مسجل مسبقاً في النظام.',
            'business_ids.required_without' => 'يجب ربط العضو بمتجر واحد على الأقل.',
            'assignments.required_without' => 'يجب ربط العضو بمتجر واحد على الأقل.',
            'password.min' => 'كلمة المرور يجب ألا تقل عن 8 خانات.',
        ]);

        $syncData = $this->normalizeSyncData($validated);
        $targetBusinessIds = array_keys($syncData);

        // التحقق الدقيق من عزل المستأجرين (Tenant Separation)
        $validBusinessCount = Business::where('user_id', $ownerId)
            ->whereIn('id', $targetBusinessIds)
            ->count();

        if ($validBusinessCount !== count($targetBusinessIds)) {
            abort(403, 'غير مصرح بربط متاجر لا تنتمي لحسابك.');
        }

        if ($actingTeamMember = $request->user('team')) {
            $assigningAdmin = collect($syncData)->contains(fn (array $pivot) => $pivot['role'] === 'admin');
            if ($assigningAdmin) {
                abort(403, 'فقط مالك الحساب يمكنه إنشاء مسؤولين جدد.');
            }

            foreach ($targetBusinessIds as $businessId) {
                if (! $actingTeamMember->hasBusinessRole($businessId, ['admin'])) {
                    abort(403, 'غير مصرح بربط متاجر لا تملك صلاحية الوصول إليها.');
                }
            }
        }

        $member = TeamMember::create([
            'user_id' => $ownerId,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => $this->resolvePrimaryRole($syncData),
            'is_active' => true,
        ]);

        $member->businesses()->sync($syncData);

        return redirect()->route('team.index')->with('success', 'تم إنشاء حساب عضو الفريق بنجاح.');
    }

    /**
     * Update the specified team member.
     */
    public function update(Request $request, TeamMember $teamMember): RedirectResponse
    {
        $ownerId = $this->getAuthorizedOwnerId($request);

        // التحقق من عزل المستأجرين
        if ($teamMember->user_id !== $ownerId) {
            abort(403, 'غير مصرح بتعديل هذا العضو.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:team_members,email,'.$teamMember->id,
                'unique:users,email',
            ],
            'password' => ['nullable', 'string', 'min:8'],
            'is_active' => ['boolean'],
            'assignments' => ['required_without:business_ids', 'array', 'min:1'],
            'assignments.*.business_id' => ['required_with:assignments', 'integer', 'exists:businesses,id'],
            'assignments.*.role' => ['required_with:assignments', 'in:admin,supervisor,agent'],
            'role' => ['required_without:assignments', 'nullable', 'in:admin,supervisor,agent'],
            'business_ids' => ['required_without:assignments', 'array', 'min:1'],
            'business_ids.*' => ['integer', 'exists:businesses,id'],
        ], [
            'email.unique' => 'البريد الإلكتروني مسجل مسبقاً في النظام.',
            'business_ids.required_without' => 'يجب ربط العضو بمتجر واحد على الأقل.',
            'assignments.required_without' => 'يجب ربط العضو بمتجر واحد على الأقل.',
        ]);

        $syncData = $this->normalizeSyncData($validated);
        $targetBusinessIds = array_keys($syncData);

        // التحقق من عزل المتاجر
        $validBusinessCount = Business::where('user_id', $ownerId)
            ->whereIn('id', $targetBusinessIds)
            ->count();

        if ($validBusinessCount !== count($targetBusinessIds)) {
            abort(403, 'غير مصرح بربط متاجر لا تنتمي لحسابك.');
        }

        if ($actingTeamMember = $request->user('team')) {
            if ($actingTeamMember->id !== $teamMember->id && $this->memberHasAnyAdminRole($teamMember)) {
                abort(403, 'فقط مالك الحساب يمكنه تعديل بيانات المسؤولين الآخرين.');
            }

            foreach ($targetBusinessIds as $businessId) {
                if (! $actingTeamMember->hasBusinessRole($businessId, ['admin'])) {
                    abort(403, 'غير مصرح بربط متاجر لا تملك صلاحية الوصول إليها.');
                }

                $newRole = $syncData[$businessId]['role'];
                $existingRole = $teamMember->roleForBusiness($businessId);

                if ($actingTeamMember->id === $teamMember->id && $newRole !== $existingRole) {
                    abort(403, 'لا يمكنك تعديل دور حسابك بنفسك.');
                }

                if ($newRole === 'admin' && $existingRole !== 'admin') {
                    abort(403, 'فقط مالك الحساب يمكنه ترقية أعضاء إلى مسؤولين.');
                }
            }

            if ($actingTeamMember->id === $teamMember->id) {
                $existingIds = $teamMember->businesses()->pluck('businesses.id')->map(fn ($id) => (int) $id)->all();
                sort($existingIds);
                $requestedIds = $targetBusinessIds;
                sort($requestedIds);
                if ($existingIds !== $requestedIds) {
                    abort(403, 'لا يمكنك تعديل متاجر حسابك بنفسك.');
                }
            }
        }

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $this->resolvePrimaryRole($syncData),
            'is_active' => $request->boolean('is_active', true),
        ];

        if (! empty($validated['password'])) {
            $updateData['password'] = $validated['password'];
        }

        $teamMember->update($updateData);
        $teamMember->businesses()->sync($syncData);
        $teamMember->clearBusinessRoleCache();

        return redirect()->route('team.index')->with('success', 'تم تحديث بيانات العضو بنجاح.');
    }

    /**
     * Toggle active/inactive status of team member.
     */
    public function toggleStatus(Request $request, TeamMember $teamMember): RedirectResponse
    {
        $ownerId = $this->getAuthorizedOwnerId($request);

        if ($teamMember->user_id !== $ownerId) {
            abort(403, 'غير مصرح بتعديل هذا العضو.');
        }

        if ($request->user('team')) {
            if ($request->user('team')->id === $teamMember->id) {
                return back()->with('error', 'لا يمكنك تغيير حالة حسابك الحالي.');
            }

            if ($this->memberHasAnyAdminRole($teamMember)) {
                abort(403, 'فقط مالك الحساب يمكنه تعطيل أو تفعيل المسؤولين الآخرين.');
            }
        }

        $teamMember->update([
            'is_active' => ! $teamMember->is_active,
        ]);

        $statusText = $teamMember->is_active ? 'تفعيل' : 'تعطيل';

        return redirect()->route('team.index')->with('success', "تم {$statusText} حساب العضو بنجاح.");
    }

    /**
     * Remove the specified team member.
     */
    public function destroy(Request $request, TeamMember $teamMember): RedirectResponse
    {
        $ownerId = $this->getAuthorizedOwnerId($request);

        if ($teamMember->user_id !== $ownerId) {
            abort(403, 'غير مصرح بحذف هذا العضو.');
        }

        if ($request->user('team')) {
            if ($request->user('team')->id === $teamMember->id) {
                return back()->with('error', 'لا يمكنك حذف حسابك الحالي.');
            }

            if ($this->memberHasAnyAdminRole($teamMember)) {
                abort(403, 'فقط مالك الحساب يمكنه حذف المسؤولين الآخرين.');
            }
        }

        $teamMember->businesses()->detach();
        $teamMember->delete();

        return redirect()->route('team.index')->with('success', 'تم حذف عضو الفريق بنجاح.');
    }
}
