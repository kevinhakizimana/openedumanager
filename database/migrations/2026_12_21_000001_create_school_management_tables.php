<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('timezone')->default('Africa/Kigali');
            $table->string('currency', 3)->default('RWF');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('school_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('role')->default('teacher')->after('password');
            $table->string('phone')->nullable()->after('role');
            $table->boolean('is_active')->default(true)->after('phone');
        });

        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('level')->nullable();
            $table->string('academic_year', 9);
            $table->unsignedSmallInteger('capacity')->default(40);
            $table->timestamps();
            $table->unique(['school_id', 'name', 'academic_year']);
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code');
            $table->timestamps();
            $table->unique(['school_id', 'code']);
        });

        Schema::create('class_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['class_id', 'course_id']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->string('student_number');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('gender', 20)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('guardian_name')->nullable();
            $table->string('guardian_phone')->nullable();
            $table->boolean('boarding')->default(false);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['school_id', 'student_number']);
            $table->index(['school_id', 'last_name', 'first_name']);
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->constrained('users');
            $table->date('date');
            $table->string('status', 20);
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'date']);
        });

        Schema::create('grade_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->constrained('users');
            $table->string('academic_year', 9);
            $table->string('term', 30);
            $table->string('assessment', 100);
            $table->decimal('score', 7, 2);
            $table->decimal('max_score', 7, 2)->default(100);
            $table->timestamps();
            $table->index(['school_id', 'academic_year', 'term']);
        });

        Schema::create('fee_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('received_by')->constrained('users');
            $table->string('receipt_number');
            $table->string('fee_type', 80);
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('RWF');
            $table->string('method', 40)->nullable();
            $table->string('status', 20)->default('paid');
            $table->timestamp('paid_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'receipt_number']);
        });

        Schema::create('meal_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('meal', 40);
            $table->string('menu', 500);
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();
            $table->unique(['school_id', 'date', 'meal']);
        });

        Schema::create('meal_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meal_plan_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('served');
            $table->timestamps();
            $table->unique(['student_id', 'meal_plan_id']);
        });

        Schema::create('student_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->constrained('users');
            $table->string('category', 30);
            $table->string('title', 120);
            $table->text('details');
            $table->date('follow_up_at')->nullable();
            $table->boolean('guardian_contacted')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_notes');
        Schema::dropIfExists('meal_records');
        Schema::dropIfExists('meal_plans');
        Schema::dropIfExists('fee_payments');
        Schema::dropIfExists('grade_records');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('students');
        Schema::dropIfExists('class_courses');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('school_classes');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('school_id');
            $table->dropColumn(['role', 'phone', 'is_active']);
        });
        Schema::dropIfExists('schools');
    }
};
