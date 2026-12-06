<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            // Basic Information
            $table->string('display_name')->nullable()->after('name');
            $table->string('logo_path', 500)->nullable()->after('display_name');
            $table->text('description')->nullable()->after('logo_path');

            // Contact Information
            $table->string('phone', 50)->nullable()->after('description');
            $table->string('alt_phone', 50)->nullable()->after('phone');
            $table->string('email')->nullable()->after('alt_phone');
            $table->string('website')->nullable()->after('email');

            // Business Address
            $table->string('address_line', 500)->nullable()->after('website');
            $table->string('holding_number', 100)->nullable()->after('address_line');
            $table->string('area')->nullable()->after('holding_number');
            $table->string('city', 100)->nullable()->after('area');
            $table->string('postal_code', 30)->nullable()->after('city');
            $table->string('country', 100)->nullable()->after('postal_code');

            // Business / Tax Information
            $table->string('business_registration_number', 100)->nullable()->after('country');
            $table->string('bin_vat_number', 100)->nullable()->after('business_registration_number');
            $table->string('tin_number', 100)->nullable()->after('bin_vat_number');
            $table->unsignedBigInteger('currency_id')->nullable()->after('tin_number');

            // Invoice & Receipt Settings
            $table->text('invoice_header_text')->nullable()->after('currency_id');
            $table->text('invoice_footer_text')->nullable()->after('invoice_header_text');
            $table->boolean('show_logo')->default(true)->after('invoice_footer_text');
            $table->boolean('show_address')->default(true)->after('show_logo');
            $table->boolean('show_contact')->default(true)->after('show_address');
            $table->string('default_print_format', 10)->default('a4')->after('show_contact');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn([
                'display_name',
                'logo_path',
                'description',
                'phone',
                'alt_phone',
                'email',
                'website',
                'address_line',
                'holding_number',
                'area',
                'city',
                'postal_code',
                'country',
                'business_registration_number',
                'bin_vat_number',
                'tin_number',
                'currency_id',
                'invoice_header_text',
                'invoice_footer_text',
                'show_logo',
                'show_address',
                'show_contact',
                'default_print_format',
            ]);
        });
    }
};
