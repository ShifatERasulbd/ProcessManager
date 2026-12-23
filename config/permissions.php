<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Super Admin Role
    |--------------------------------------------------------------------------
    |
    | Users with this role pass every permission check, including checks for
    | permissions added later. The role cannot be renamed or deleted.
    |
    */

    'super_admin_role' => 'super-admin',

    /*
    |--------------------------------------------------------------------------
    | Superior Roles
    |--------------------------------------------------------------------------
    |
    | Users with any of these role slugs are "superiors". The Approval Emails
    | page's "Set Superior Email" button adds their email addresses to the
    | approval list, and the add and edit forms' Superior picker lists them.
    | A role's slug follows its name, so both spellings are listed: renaming
    | the "Supirior" role to "Superior" keeps it working.
    |
    */

    'superior_roles' => ['superior', 'supirior'],

    /*
    |--------------------------------------------------------------------------
    | Actions and Resources
    |--------------------------------------------------------------------------
    |
    | Every resource gets one permission per action, with the slug
    | "{action}-{resource}" (for example "update-users"). After adding a
    | resource here, run: php artisan db:seed --class=RolePermissionSeeder
    |
    */

    'actions' => ['create', 'read', 'update', 'delete'],

    'resources' => [
        'users' => 'Users',
        'roles' => 'Roles',
        'buying-offices' => 'Buying Offices',
        'customers' => 'Customers',
        'suppliers' => 'Suppliers',
        'supplier-categories' => 'Supplier Categories',
        'fabric-mills' => 'Fabric Mills',
        'orders' => 'Orders',
        'ie-technical' => 'IE Technical',
        'cad' => 'CAD',
        'deadlines' => 'Deadlines',
        'samples' => 'Samples',
        'approval-email' => 'Approval Emails',
    ],

];
