<?php

namespace Database\Seeders;

use App\Models\Classroom;
use App\Models\LearningModule;
use App\Models\School;
use App\Models\User;
use App\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FoundationSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->call(AdminSeeder::class);

            $school = School::firstOrCreate(
                ['code' => 'SVIL-DEMO'],
                ['name' => 'MIN 2 Garut'],
            );
            if ($school->name !== 'MIN 2 Garut') {
                $school->forceFill(['name' => 'MIN 2 Garut'])->save();
            }
            $classroom = Classroom::firstOrCreate(
                ['school_id' => $school->id, 'name' => 'Kelas V Demo', 'academic_year' => '2026/2027'],
            );

            if ($classroom->archived_at) {
                throw new RuntimeException('Kelas demo telah diarsipkan. Seeder tidak membuka kembali kelas tersebut.');
            }

            $teacher = $this->teacher($school);
            $classroom->users()->syncWithoutDetaching([$teacher->id]);

            $admin = User::query()->where('role', Role::Admin)->whereNotNull('email')->orderBy('id')->firstOrFail();
            if (Artisan::call('svil:import-lkpd', ['--by' => $admin->email, '--no-interaction' => true]) !== 0) {
                throw new RuntimeException('Impor LKPD awal gagal. Data dasar tidak disimpan.');
            }

            if ($classroom->wasRecentlyCreated) {
                $classroom->activatePublishedLearningModules();
            }

            if (! $classroom->active_lkpd_id) {
                $module = LearningModule::query()
                    ->whereNull('classroom_id')
                    ->where('topic', 0)
                    ->where('status', 'published')
                    ->first();

                if ($module) {
                    $classroom->forceFill(['active_lkpd_id' => $module->id])->save();
                }
            }
        });

        $this->command?->info('Data dasar SVIL siap: admin, sekolah MIN 2 Garut, kelas Kelas V Demo, guru guru1, dan empat LKPD.');
        $this->command?->info('Pada instalasi baru, akun demo: admin/admin123 dan guru1/guru123. Password akun yang sudah ada tidak diubah.');
    }

    private function teacher(School $school): User
    {
        $matches = User::query()
            ->where('username', 'guru1')
            ->orWhere('email', 'guru@gmail.com')
            ->get();

        if ($matches->count() > 1 || $matches->contains(fn (User $user): bool => $user->role !== Role::Teacher)) {
            throw new RuntimeException('Identitas guru demo bertabrakan dengan akun lain. Seeder dihentikan.');
        }

        $teacher = $matches->first();
        if ($teacher) {
            if ($teacher->school_id && (int) $teacher->school_id !== $school->id) {
                throw new RuntimeException('Akun guru demo sudah terhubung ke sekolah lain. Seeder tidak memindahkan akun.');
            }
            if (! $teacher->school_id) {
                $teacher->forceFill(['school_id' => $school->id])->save();
            }

            return $teacher;
        }

        return User::create([
            'name' => 'Guru MIN 2 Garut',
            'username' => 'guru1',
            'email' => 'guru@gmail.com',
            'password' => 'guru123',
            'role' => Role::Teacher,
            'school_id' => $school->id,
            'is_active' => true,
        ]);
    }
}
