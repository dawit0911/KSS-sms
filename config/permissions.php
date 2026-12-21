<?php

/*
| Source of truth for permissions and for which role gets which permission.
| After editing, run: php artisan db:seed   (safe to repeat)
|
| Permissions say WHAT a role may do. Policies (later) still limit WHICH records:
| a teacher sees only assigned classes, a parent only verified children.
|
| Role rules: '*' = everything, 'module.*' = a whole module,
| 'module.action' = one permission, '!rule' = remove it again.
*/

return [

    'permissions' => [
        'users' => [
            'view' => 'View user accounts',
            'create' => 'Create user accounts',
            'update' => 'Edit user accounts',
            'suspend' => 'Suspend or reactivate accounts',
            'reset_password' => 'Issue activation codes and reset passwords',
        ],
        'roles' => [
            'view' => 'View roles and permissions',
            'manage' => 'Change what roles can do',
            'assign' => 'Assign non-admin roles to users',
            'assign_admin' => 'Assign Super Admin and School Admin roles',
        ],
        'audit' => [
            'view' => 'View the audit log',
        ],
        'settings' => [
            'view' => 'View school settings',
            'manage' => 'Change school settings',
        ],
        'academic' => [
            'view' => 'View years, terms, classes, sections and subjects',
            'manage' => 'Manage years, terms, classes, sections and subjects',
        ],
        'teachers' => [
            'view' => 'View teachers',
            'manage' => 'Create and edit teachers',
        ],
        'assignments' => [
            'manage' => 'Assign teachers to classes, subjects and sections',
        ],
        'students' => [
            'view' => 'View student records',
            'create' => 'Register students',
            'update' => 'Edit student records',
            'delete' => 'Remove student records',
            'import' => 'Import students from Excel',
            'view_own' => 'View own record or own verified children',
        ],
        'guardians' => [
            'view' => 'View parents and guardians',
            'manage' => 'Create and edit parents and guardians',
            'verify_links' => 'Verify parent-student links',
        ],
        'enrollments' => [
            'manage' => 'Enroll and promote students',
        ],
        'attendance' => [
            'view' => 'View attendance',
            'record' => 'Record attendance',
            'correct' => 'Correct attendance after the edit window',
            'delete' => 'Delete attendance records',
            'view_own' => 'View own or own children attendance',
        ],
        'exams' => [
            'view' => 'View examinations',
            'manage' => 'Create and edit examinations',
            'publish' => 'Open, close and publish examinations',
        ],
        'marks' => [
            'view' => 'View marks',
            'enter' => 'Enter marks',
            'correct' => 'Correct marks after an exam is closed',
        ],
        'results' => [
            'view' => 'View results',
            'publish' => 'Publish results',
            'view_own' => 'View own or own children results',
        ],
        'reportcards' => [
            'generate' => 'Generate report cards',
            'view' => 'View report cards',
            'view_own' => 'View own or own children report cards',
        ],
        'announcements' => [
            'view' => 'View announcements',
            'create' => 'Create announcements for classes',
            'publish_school' => 'Publish school-wide announcements',
        ],
        'notifications' => [
            'view_delivery' => 'View notification delivery status',
        ],
        'telegram' => [
            'issue_link_codes' => 'Issue Telegram link codes',
        ],
    ],

    'roles' => [

        'super-admin' => ['*'],

        'school-admin' => ['*', '!audit.view', '!roles.manage', '!roles.assign_admin'],

        'registrar' => [
            'users.view', 'users.create', 'users.reset_password',
            'academic.view', 'teachers.view',
            'students.view', 'students.create', 'students.update', 'students.import',
            'guardians.*',
            'enrollments.manage',
            'attendance.view',
            'announcements.view',
            'telegram.issue_link_codes',
        ],

        'academic-head' => [
            'academic.view', 'academic.manage',
            'teachers.view', 'assignments.manage',
            'students.view',
            'attendance.view', 'attendance.correct',
            'exams.view', 'exams.manage', 'exams.publish',
            'marks.view', 'marks.correct',
            'results.view', 'results.publish',
            'reportcards.generate', 'reportcards.view',
            'announcements.view', 'announcements.create',
        ],

        // To decide later: may teachers create their own quizzes (exams.manage)?
        'teacher' => [
            'academic.view',
            'students.view',
            'attendance.view', 'attendance.record',
            'exams.view',
            'marks.view', 'marks.enter',
            'results.view',
            'announcements.view', 'announcements.create',
        ],

        'parent' => [
            'students.view_own', 'attendance.view_own',
            'results.view_own', 'reportcards.view_own',
            'announcements.view',
        ],

        'student' => [
            'students.view_own', 'attendance.view_own',
            'results.view_own', 'reportcards.view_own',
            'announcements.view',
        ],
    ],
        // Which roles an account holder may grant when creating accounts, and
    // whose accounts they may see and manage.
    'assignable_roles' => [
        'super-admin' => ['super-admin', 'school-admin', 'registrar', 'academic-head', 'teacher', 'parent', 'student'],
        'school-admin' => ['registrar', 'academic-head', 'teacher', 'parent', 'student'],
        'registrar' => ['parent', 'student'],
    ],
];