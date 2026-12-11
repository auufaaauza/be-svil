<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Classroom;
use App\Models\LearningGroup;
use App\Models\School;
use App\Models\User;
use App\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request): UserResource
    {
        $login = Str::lower(trim($request->validated('login')));
        $field = str_contains($login, '@') ? 'email' : 'username';
        if (! Auth::guard('web')->attempt([$field => $login, 'password' => $request->validated('password'), 'is_active' => true])) {
            throw ValidationException::withMessages(['login' => ['Username, email, atau kata sandi tidak cocok.']]);
        }
        $request->session()->regenerate();

        return new UserResource($request->user('web')->load('school'));
    }

    public function register(RegisterRequest $request): UserResource
    {
        $user = DB::transaction(function () use ($request) {
            $classroom = Classroom::whereNull('archived_at')
                ->where('school_id', $request->validated('school_id'))
                ->lockForUpdate()
                ->findOrFail($request->validated('classroom_id'));
            $user = User::create([
                ...$request->safe()->only(['name', 'username', 'password']),
                'email' => null,
                'role' => Role::Student, 'school_id' => $classroom->school_id, 'is_active' => true,
            ]);
            $classroom->users()->attach($user);
            $this->assignToLearningGroup($classroom, $user);

            return $user;
        });
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return new UserResource($user->load('school'));
    }

    public function registrationOptions(): JsonResponse
    {
        $schools = School::query()
            ->whereHas('classrooms', fn ($query) => $query->whereNull('archived_at'))
            ->with(['classrooms' => fn ($query) => $query->whereNull('archived_at')->orderBy('name')->select(['id', 'school_id', 'name', 'academic_year'])])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (School $school): array => [
                'id' => $school->id,
                'name' => $school->name,
                'classrooms' => $school->classrooms->map(fn (Classroom $classroom): array => [
                    'id' => $classroom->id,
                    'name' => $classroom->name,
                    'academicYear' => $classroom->academic_year,
                ])->values(),
            ])
            ->values();

        return response()->json(['data' => ['schools' => $schools]]);
    }

    private function assignToLearningGroup(Classroom $classroom, User $student): void
    {
        $group = LearningGroup::query()
            ->where('classroom_id', $classroom->id)
            ->whereNull('archived_at')
            // Group work freezes its member_ids. Keep a new student out of groups
            // whose saved LKPD work would deny that student access.
            ->whereDoesntHave('works', fn ($query) => $query
                ->whereNotNull('member_ids')
                ->whereJsonDoesntContain('member_ids', $student->id))
            ->withCount('users')
            ->orderBy('users_count')
            ->orderBy('id')
            ->get()
            ->first(fn (LearningGroup $candidate): bool => $candidate->users_count < 10);

        if (! $group) {
            $number = 1;
            do {
                $name = 'Kelompok '.$number++;
            } while (LearningGroup::query()->where('classroom_id', $classroom->id)->where('name', $name)->exists());

            $group = LearningGroup::create(['classroom_id' => $classroom->id, 'name' => $name]);
        }

        $group->users()->syncWithoutDetaching([$student->id]);
    }

    public function me(Request $request): JsonResponse
    {
        return (new UserResource($request->user()->load('school')))->response()->setStatusCode(200);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Berhasil keluar.']);
    }
}
