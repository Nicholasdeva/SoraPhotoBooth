<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 30)->nullable()->unique()->after('name');
        });

        DB::transaction(function (): void {
            $users = DB::table('users')
                ->orderBy('id')
                ->get(['id', 'name', 'email', 'role']);
            $firstAdmin = $users->firstWhere('role', 'admin');
            $used = [];

            if ($firstAdmin) {
                DB::table('users')->where('id', $firstAdmin->id)->update([
                    'username' => 'nicholas',
                ]);
                $used['nicholas'] = true;
            }

            foreach ($users as $user) {
                if ($firstAdmin && $user->id === $firstAdmin->id) {
                    continue;
                }

                $emailName = Str::before((string) $user->email, '@');
                $base = Str::slug($emailName);
                $base = $base !== '' ? $base : Str::slug((string) $user->name);
                $base = $base !== '' ? $base : 'user-'.$user->id;
                $base = Str::limit($base, 30, '');
                $username = $base;
                $suffix = 2;

                while (isset($used[$username])) {
                    $ending = '-'.$suffix++;
                    $username = Str::limit($base, 30 - Str::length($ending), '').$ending;
                }

                DB::table('users')->where('id', $user->id)->update([
                    'username' => $username,
                ]);
                $used[$username] = true;
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
