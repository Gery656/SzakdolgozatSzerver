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
        Schema::create('catalogs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('lengthInMin');
            $table->enum('type',['code','qr','bluetooth','nfc']);
            $table->boolean('isGPSNeeded');
            $table->string('signUpCode')->nullable();
            $table->decimal("latitude",10,8)->nullable();
            $table->decimal("longitude",11,8)->nullable();
            $table->string('qrFileName')->nullable();

            $table->unsignedBigInteger('event_id');
            $table->foreign('event_id')->references('id')->on('events')->onDelete("cascade");

            $table->unsignedBigInteger('bluetooth_device_id')->nullable();
            $table->foreign('bluetooth_device_id')->references('id')->on('bluetooth_devices')->onDelete("set null");
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('catalogs');
    }
};
