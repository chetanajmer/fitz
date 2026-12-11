<?php

use App\Enums\Role as RoleEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Referral partners: people who sell Fitnix to gyms. Each partner signs in to the partner panel, shares a referral
 * link (code) for gym registration, sets free trials and monthly fees for their gyms within the limits set here,
 * and earns commission_percent of the payments those gyms make.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 16)->unique();
            $table->decimal('commission_percent', 5, 2)->default(30);
            $table->unsignedTinyInteger('max_trial_months')->default(3);
            $table->decimal('min_monthly_fee', 10, 2)->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Deploys run migrations but not seeders: create the role here (the seeder keeps it in sync later).
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = Role::findOrCreate(RoleEnum::Partner->value, 'web');
        $role->syncPermissions(collect(RoleEnum::Partner->permissions())->map(fn (string $name) => Permission::findOrCreate($name, 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
