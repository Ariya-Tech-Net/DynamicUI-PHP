<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The platform settings screen's store (`dynamic-ui.platform_settings`).
 *
 * Key → value rather than a column per setting: the field list is the
 * package's `PlatformSettingsSchema`, and a new field there must not need a
 * migration in every host that has ever installed the package.
 *
 * Created whether or not the screen is enabled. A migration that only runs
 * when an env flag is set would leave an install that flips the flag later
 * with no table and no migration left to run.
 */
return new class () extends Migration
{
    public function up(): void
    {
        Schema::create('dynamic_ui_platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dynamic_ui_platform_settings');
    }
};
