# Role Management

Role-based access control: each user has zero or more roles, each role has a set of
permissions, and a user can do whatever any of their roles allows.

## Setup

```bash
php artisan migrate
php artisan db:seed --class=RolePermissionSeeder
```

The seeder creates the permissions and the **Super Admin** role. If nobody has Super Admin
yet, it gives the role to the oldest user account. To choose who gets it:

```bash
php artisan user:assign-role someone@example.com super-admin
php artisan user:assign-role someone@example.com super-admin --remove
```

## Permissions

Permissions are `{action}-{resource}` slugs, for example `update-users`. Actions and
resources are listed in `config/permissions.php`:

| Resource  | Permissions                                                     |
|-----------|-----------------------------------------------------------------|
| users     | create-users, read-users, update-users, delete-users            |
| roles     | create-roles, read-roles, update-roles, delete-roles            |
| customers | create-customers, read-customers, update-customers, delete-customers |
| orders    | create-orders, read-orders, update-orders, delete-orders        |

**To add a module:** add it to `resources` in `config/permissions.php` and run the seeder again.
It only adds what is missing.

## Rules

- **Super Admin** passes every check, including permissions added later. The role can't be
  renamed, have its permissions edited, or be deleted. At least one user must always keep it.
- **No privilege escalation.** A user who is not Super Admin can only:
  - grant permissions they already have when creating or editing a role;
  - assign or remove roles whose permissions they all hold (so only a Super Admin can assign Super Admin);
  - edit or delete users who have no access they lack.
- Everyone can view and edit their own profile, but changing roles needs `update-users`.
- Nobody can delete their own account.
- Users without a role can sign in and see the dashboard only. This includes self-registered and Google sign-ups.
- Role and membership changes are written to the activity log.

## Checking permissions

### Backend

Permission slugs are Laravel gate abilities (see `AppServiceProvider`):

```php
Route::get('/orders', [OrderController::class, 'index'])->middleware('can:read-orders');

$request->user()->can('update-orders');
$user->hasPermission('update-orders');
$user->hasRole('super-admin');
```

### Frontend

```jsx
const { can } = useAppContext();
can('update', 'orders');   // or can('update-orders')

<Route path="/orders" element={<RequirePermission permission="read-orders"><Orders /></RequirePermission>} />
```

Sidebar items take a `permission` key and are hidden from users who lack it.
After a change that may affect the signed-in user's access, call `refreshUser()` from the context.

## API

All endpoints need a signed-in user.

| Method | Endpoint                      | Permission                                   |
|--------|-------------------------------|----------------------------------------------|
| GET    | /api/user                     | none (returns `roles`, `permissions`, `is_super_admin`) |
| GET    | /api/users                    | read-users (each user has `roles` and `can_manage`) |
| POST   | /api/users                    | create-users (optional `role_ids: []`)       |
| GET    | /api/users/{id}               | read-users, or your own account              |
| PUT    | /api/users/{id}               | update-users, or your own account (`role_ids` needs update-users) |
| DELETE | /api/users/{id}               | delete-users                                 |
| GET    | /api/roles                    | read-roles (each role has `users_count`, `can_edit`, `can_delete`) |
| GET    | /api/roles/options            | read-roles, create-users or update-users (role picker; each has `assignable`) |
| POST   | /api/roles                    | create-roles: `{ name, permission_ids, user_ids? }` |
| GET    | /api/roles/{id}               | read-roles (includes `users`)                |
| PUT    | /api/roles/{id}               | update-roles: `{ name, permission_ids, user_ids? }` |
| DELETE | /api/roles/{id}               | delete-roles (removes the role from its users) |
| GET    | /api/orders                   | read-orders (each has `buying_office` and `customer` as `{id, name}`, and `submission_variance_days`: + delay, − advance, null = not submitted) |
| POST   | /api/orders                   | create-orders                                |
| GET    | /api/orders/{id}              | read-orders                                  |
| PUT    | /api/orders/{id}              | update-orders                                |
| DELETE | /api/orders/{id}              | delete-orders (soft delete)                  |
| GET    | /api/buying-offices           | read-, create- or update-orders              |
| POST   | /api/buying-offices           | create- or update-orders (`{name}`; an existing name, any case, returns that record) |
| GET    | /api/customers                | read-, create- or update-orders              |
| POST   | /api/customers                | create- or update-orders (same as buying offices) |
| GET    | /api/permissions              | read-roles                                   |
| GET    | /api/permissions/by-category  | read-roles (each permission has `grantable`) |

`user_ids` replaces a role's members and needs `update-users`. Leave it out to keep the members unchanged.

## Files

- Backend: `config/permissions.php`, `app/Models/{Role,Permission,User}.php`,
  `app/Http/Controllers/{Role,Permission,User}Controller.php`, `app/Providers/AppServiceProvider.php`,
  `routes/web.php`, `routes/console.php`, `database/seeders/RolePermissionSeeder.php`,
  `database/migrations/2026_12_09_*`
- Frontend: `resources/js/context/AppContext.jsx`, `resources/js/components/require-permission.jsx`,
  `resources/js/components/role/*`, `resources/js/components/user/roleAssignment.jsx`,
  `resources/js/pages/Role/*`, `resources/js/pages/User/*`, `resources/js/components/app-sidebar.jsx`
