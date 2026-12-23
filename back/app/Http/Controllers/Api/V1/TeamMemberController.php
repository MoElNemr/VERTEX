<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Business;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeamMemberController extends Controller
{
    /**
     * List team members, assignable stores, and stats.
     */
    public function index(Request $request): JsonResponse
    {
        $ownerId = $this->getAuthorizedOwnerId($request);
        $actor = $this->resolveActor($request);
        $actingTeamMember = $actor instanceof TeamMember ? $actor : null;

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

            $query->whereHas('businesses', function ($bQ) use ($filterRole, $filterBusinessId): void {
                if ($filterBusinessId) {
                    $bQ->where('businesses.id', $filterBusinessId);
                }
                if ($filterRole) {
                    $bQ->where('business_team_member.role', $filterRole);
                }
            });
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $members = $query->latest()->get();

        $allMembers = TeamMember::where('user_id', $ownerId)->with('businesses:id,name')->get();
        $currentBusinessId = app(TenantContext::class)->id();

        $effectiveRoles = $allMembers->map(function (TeamMember $member) use ($currentBusinessId): string {
            if ($currentBusinessId && ($pivotRole = $member->roleForBusiness((int) $currentBusinessId))) {
                return $pivotRole;
            }

            return $member->businesses->first()?->pivot?->role ?? $member->role;
        });

        $stats = [
            'total' => $allMembers->count(),
            'admins' => $effectiveRoles->filter(fn (string $r): bool => $r === 'admin')->count(),
            'supervisors' => $effectiveRoles->filter(fn (string $r): bool => $r === 'supervisor')->count(),
            'agents' => $effectiveRoles->filter(fn (string $r): bool => $r === 'agent')->count(),
            'active' => $allMembers->where('is_active', true)->count(),
        ];

        return response()->json([
            'data' => [
                'members' => $members,
                'businesses' => $businesses,
                'stats' => $stats,
                'filters' => $request->only(['search', 'role', 'business_id']),
            ],
        ]);
    }

    /**
     * Create a new team member with per-store role assignments.
     */
    public function store(Request $request): JsonResponse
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

        $validBusinessCount = Business::where('user_id', $ownerId)
            ->whereIn('id', $targetBusinessIds)
            ->count();

        if ($validBusinessCount !== count($targetBusinessIds)) {
            abort(403, 'غير مصرح بربط متاجر لا تنتمي لحسابك.');
        }

        $actor = $this->resolveActor($request);
        if ($actor instanceof TeamMember) {
            $assigningAdmin = collect($syncData)->contains(fn (array $pivot): bool => $pivot['role'] === 'admin');
            if ($assigningAdmin) {
                abort(403, 'فقط مالك الحساب يمكنه إنشاء مسؤولين جدد.');
            }

            foreach ($targetBusinessIds as $businessId) {
                if (! $actor->hasBusinessRole($businessId, ['admin'])) {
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
        $member->load('businesses:id,name');

        return response()->json([
            'data' => ['member' => $member],
            'message' => 'تم إنشاء حساب عضو الفريق بنجاح.',
        ], 201);
    }

    /**
     * Update an existing team member and per-store role pivot.
     */
    public function update(Request $request, TeamMember $teamMember): JsonResponse
    {
        $ownerId = $this->getAuthorizedOwnerId($request);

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

        $validBusinessCount = Business::where('user_id', $ownerId)
            ->whereIn('id', $targetBusinessIds)
            ->count();

        if ($validBusinessCount !== count($targetBusinessIds)) {
            abort(403, 'غير مصرح بربط متاجر لا تنتمي لحسابك.');
        }

        $actor = $this->resolveActor($request);
        if ($actor instanceof TeamMember) {
            if ($actor->id !== $teamMember->id && $this->memberHasAnyAdminRole($teamMember)) {
                abort(403, 'فقط مالك الحساب يمكنه تعديل بيانات المسؤولين الآخرين.');
            }

            foreach ($targetBusinessIds as $businessId) {
                if (! $actor->hasBusinessRole($businessId, ['admin'])) {
                    abort(403, 'غير مصرح بربط متاجر لا تملك صلاحية الوصول إليها.');
                }

                $newRole = $syncData[$businessId]['role'];
                $existingRole = $teamMember->roleForBusiness($businessId);

                if ($actor->id === $teamMember->id && $newRole !== $existingRole) {
                    abort(403, 'لا يمكنك تعديل دور حسابك بنفسك.');
                }

                if ($newRole === 'admin' && $existingRole !== 'admin') {
                    abort(403, 'فقط مالك الحساب يمكنه ترقية أعضاء إلى مسؤولين.');
                }
            }

            if ($actor->id === $teamMember->id) {
                $existingIds = $teamMember->businesses()->pluck('businesses.id')->map(fn ($id): int => (int) $id)->all();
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

        if (! $teamMember->is_active) {
            $teamMember->tokens()->delete();
        }

        return response()->json([
            'data' => ['member' => $teamMember->fresh('businesses:id,name')],
            'message' => 'تم تحديث بيانات العضو بنجاح.',
        ]);
    }

    /**
     * Toggle active/inactive status of a team member and revoke tokens if disabled.
     */
    public function toggleStatus(Request $request, TeamMember $teamMember): JsonResponse
    {
        $ownerId = $this->getAuthorizedOwnerId($request);

        if ($teamMember->user_id !== $ownerId) {
            abort(403, 'غير مصرح بتعديل هذا العضو.');
        }

        $actor = $this->resolveActor($request);
        if ($actor instanceof TeamMember) {
            if ($actor->id === $teamMember->id) {
                return response()->json([
                    'message' => 'لا يمكنك تغيير حالة حسابك الحالي.',
                ], 422);
            }

            if ($this->memberHasAnyAdminRole($teamMember)) {
                abort(403, 'فقط مالك الحساب يمكنه تعطيل أو تفعيل المسؤولين الآخرين.');
            }
        }

        $teamMember->update([
            'is_active' => ! $teamMember->is_active,
        ]);

        if (! $teamMember->is_active) {
            $teamMember->tokens()->delete();
        }

        $statusText = $teamMember->is_active ? 'تفعيل' : 'تعطيل';

        return response()->json([
            'data' => ['member' => $teamMember->fresh('businesses:id,name')],
            'message' => "تم {$statusText} حساب العضو بنجاح.",
        ]);
    }

    /**
     * Delete a team member.
     */
    public function destroy(Request $request, TeamMember $teamMember): JsonResponse
    {
        $ownerId = $this->getAuthorizedOwnerId($request);

        if ($teamMember->user_id !== $ownerId) {
            abort(403, 'غير مصرح بحذف هذا العضو.');
        }

        $actor = $this->resolveActor($request);
        if ($actor instanceof TeamMember) {
            if ($actor->id === $teamMember->id) {
                return response()->json([
                    'message' => 'لا يمكنك حذف حسابك الحالي.',
                ], 422);
            }

            if ($this->memberHasAnyAdminRole($teamMember)) {
                abort(403, 'فقط مالك الحساب يمكنه حذف المسؤولين الآخرين.');
            }
        }

        $teamMember->tokens()->delete();
        $teamMember->businesses()->detach();
        $teamMember->delete();

        return response()->json([
            'data' => null,
            'message' => 'تم حذف عضو الفريق بنجاح.',
        ]);
    }

    protected function getAuthorizedOwnerId(Request $request): int
    {
        $actor = $this->resolveActor($request);
        $currentBusinessId = app(TenantContext::class)->id();

        if ($actor instanceof Admin) {
            if ($currentBusinessId) {
                $currentBiz = Business::find($currentBusinessId);
                if ($currentBiz) {
                    return $currentBiz->user_id;
                }
            }

            abort(403, 'يرجى تحديد المتجر النشط أولاً.');
        }

        if ($actor instanceof User) {
            return $actor->id;
        }

        $isAdminInCurrentStore = $currentBusinessId
            ? $actor->hasBusinessRole((int) $currentBusinessId, ['admin'])
            : ($actor->is_active && $actor->businesses()->wherePivot('role', 'admin')->exists());

        if (! $isAdminInCurrentStore) {
            abort(403, 'غير مصرح لك بإدارة فريق العمل. الصلاحية متاحة للمسؤولين فقط.');
        }

        return $actor->user_id;
    }

    protected function memberHasAnyAdminRole(TeamMember $teamMember): bool
    {
        if ($teamMember->businesses()->wherePivot('role', 'admin')->exists()) {
            return true;
        }

        return $teamMember->role === 'admin' && ! $teamMember->businesses()->exists();
    }

    /**
     * @param  array<string, mixed>  $validated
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
}
