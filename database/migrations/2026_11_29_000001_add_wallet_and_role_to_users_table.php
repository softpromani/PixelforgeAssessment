<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
            $table->unsignedBigInteger('balance_nanodollars')->default(0)->after('is_admin');
            $table->unsignedBigInteger('reserved_nanodollars')->default(0)->after('balance_nanodollars');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_admin', 'balance_nanodollars', 'reserved_nanodollars']);
        });
    }
};
