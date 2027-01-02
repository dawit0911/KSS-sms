<?php

use App\Http\Controllers\AcademicTermController;
use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\TeacherAssignmentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\Auth\ActivationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ClassSubjectController;
use App\Http\Controllers\SchoolClassController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentEnrollmentController;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\GuardianLinkController;
use App\Http\Controllers\ImportController;

Route::redirect('/', '/login');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    Route::get('/activate', [ActivationController::class, 'create'])->name('activate');
    Route::post('/activate', [ActivationController::class, 'store']);
});

Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::view('/dashboard', 'dashboard')->name('dashboard');

    Route::get('/account/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::post('/users/{user}/suspend', [UserController::class, 'suspend'])->name('users.suspend');
    Route::post('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
    Route::post('/users/{user}/activation-code', [UserController::class, 'issueCode'])->name('users.code');
    Route::put('/users/{user}/roles', [UserController::class, 'updateRoles'])->name('users.roles');
    
    Route::get('/teachers', [TeacherController::class, 'index'])->name('teachers.index');
    Route::get('/teachers/create', [TeacherController::class, 'create'])->name('teachers.create');
    Route::post('/teachers', [TeacherController::class, 'store'])->name('teachers.store');
    Route::get('/teachers/{teacher}', [TeacherController::class, 'show'])->name('teachers.show');
    Route::put('/teachers/{teacher}', [TeacherController::class, 'update'])->name('teachers.update');
    Route::post('/teachers/{teacher}/account', [TeacherController::class, 'createAccount'])->name('teachers.account');
    Route::post('/teachers/{teacher}/link-account', [TeacherController::class, 'linkAccount'])->name('teachers.link');
    Route::post('/teachers/{teacher}/assignments', [TeacherAssignmentController::class, 'store'])->name('assignments.store');
    Route::post('/assignments/{assignment}/toggle', [TeacherAssignmentController::class, 'toggle'])->name('assignments.toggle');

    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/create', [StudentController::class, 'create'])->name('students.create');
    Route::post('/students', [StudentController::class, 'store'])->name('students.store');
    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
    Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
    Route::post('/students/{student}/account', [StudentController::class, 'createAccount'])->name('students.account');
    Route::post('/students/{student}/enrollments', [StudentEnrollmentController::class, 'store'])->name('enrollments.store');
    Route::post('/students/{student}/promote', [StudentEnrollmentController::class, 'promote'])->name('enrollments.promote');
    Route::put('/enrollments/{enrollment}', [StudentEnrollmentController::class, 'update'])->name('enrollments.update');

    Route::get('/guardians', [GuardianController::class, 'index'])->name('guardians.index');
    Route::get('/guardians/create', [GuardianController::class, 'create'])->name('guardians.create');
    Route::post('/guardians', [GuardianController::class, 'store'])->name('guardians.store');
    Route::get('/guardians/{guardian}', [GuardianController::class, 'show'])->name('guardians.show');
    Route::put('/guardians/{guardian}', [GuardianController::class, 'update'])->name('guardians.update');
    Route::post('/guardians/{guardian}/toggle', [GuardianController::class, 'toggle'])->name('guardians.toggle');
    Route::post('/guardians/{guardian}/account', [GuardianController::class, 'createAccount'])->name('guardians.account');
    Route::post('/guardians/{guardian}/link-account', [GuardianController::class, 'linkAccount'])->name('guardians.link-account');
    Route::post('/guardians/{guardian}/students', [GuardianLinkController::class, 'storeFromGuardian'])->name('guardian-links.from-guardian');

    Route::post('/students/{student}/guardians/new', [GuardianLinkController::class, 'storeNew'])->name('guardian-links.new');
    Route::post('/students/{student}/guardians/existing', [GuardianLinkController::class, 'storeExisting'])->name('guardian-links.existing');
    Route::put('/students/{student}/guardians/{guardian}', [GuardianLinkController::class, 'update'])->name('guardian-links.update');
    Route::post('/students/{student}/guardians/{guardian}/verify', [GuardianLinkController::class, 'verify'])->name('guardian-links.verify');
    Route::post('/students/{student}/guardians/{guardian}/revoke', [GuardianLinkController::class, 'revoke'])->name('guardian-links.revoke');
    
    Route::get('/imports/students', [ImportController::class, 'index'])->name('imports.students.index');
    Route::get('/imports/students/template', [ImportController::class, 'template'])->name('imports.students.template');
    Route::post('/imports/students', [ImportController::class, 'store'])->name('imports.students.store');
    Route::get('/imports/{batch}', [ImportController::class, 'show'])->name('imports.show');
    Route::post('/imports/{batch}/confirm', [ImportController::class, 'confirm'])->name('imports.confirm');
    Route::post('/imports/{batch}/discard', [ImportController::class, 'discard'])->name('imports.discard');
    
    Route::prefix('academic')->group(function () {
        Route::get('/years', [AcademicYearController::class, 'index'])->name('years.index');
        Route::post('/years', [AcademicYearController::class, 'store'])->name('years.store');
        Route::get('/years/{year}', [AcademicYearController::class, 'show'])->name('years.show');
        Route::put('/years/{year}', [AcademicYearController::class, 'update'])->name('years.update');
        Route::post('/years/{year}/current', [AcademicYearController::class, 'makeCurrent'])->name('years.current');
        Route::post('/years/{year}/toggle', [AcademicYearController::class, 'toggle'])->name('years.toggle');

        Route::post('/years/{year}/terms', [AcademicTermController::class, 'store'])->name('terms.store');
        Route::put('/terms/{term}', [AcademicTermController::class, 'update'])->name('terms.update');
        Route::post('/terms/{term}/current', [AcademicTermController::class, 'makeCurrent'])->name('terms.current');
        Route::post('/terms/{term}/toggle', [AcademicTermController::class, 'toggle'])->name('terms.toggle');
        
        Route::get('/classes', [SchoolClassController::class, 'index'])->name('classes.index');
        Route::post('/classes', [SchoolClassController::class, 'store'])->name('classes.store');
        Route::put('/classes/{schoolClass}', [SchoolClassController::class, 'update'])->name('classes.update');
        Route::post('/classes/{schoolClass}/toggle', [SchoolClassController::class, 'toggle'])->name('classes.toggle');
        Route::post('/classes/{schoolClass}/sections', [SectionController::class, 'store'])->name('sections.store');

        Route::put('/sections/{section}', [SectionController::class, 'update'])->name('sections.update');
        Route::post('/sections/{section}/toggle', [SectionController::class, 'toggle'])->name('sections.toggle');

        Route::get('/subjects', [SubjectController::class, 'index'])->name('subjects.index');
        Route::post('/subjects', [SubjectController::class, 'store'])->name('subjects.store');
        Route::put('/subjects/{subject}', [SubjectController::class, 'update'])->name('subjects.update');
        Route::post('/subjects/{subject}/toggle', [SubjectController::class, 'toggle'])->name('subjects.toggle');

        Route::get('/class-subjects', [ClassSubjectController::class, 'index'])->name('class-subjects.index');
        Route::put('/class-subjects/{year}/{schoolClass}', [ClassSubjectController::class, 'sync'])->name('class-subjects.sync');
        Route::post('/class-subjects/{year}/copy', [ClassSubjectController::class, 'copy'])->name('class-subjects.copy');
    });
});