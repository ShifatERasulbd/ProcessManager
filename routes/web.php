<?php


use App\Http\Controllers\AuthController;

use App\Http\Controllers\UserController;
use App\Http\Controllers\MailAccountController;

use App\Http\Controllers\RoleController;

use App\Http\Controllers\PermissionController;

use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderDetailsController;

use App\Http\Controllers\IeTechnicalController;

use App\Http\Controllers\CadEntryController;

use App\Http\Controllers\SampleController;
use App\Http\Controllers\SearchController;

use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\FabricMillController;

use App\Http\Controllers\MailboxController;

use App\Http\Controllers\OrderSupplierEmailController;
use App\Http\Controllers\OrderSupplierReplyController;

use App\Http\Controllers\BuyingOfficeController;

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeadlineController;

use App\Http\Controllers\SupplierCategoryController;
use App\Http\Controllers\SupplierController;

use App\Http\Controllers\ApprovalEmailController;

use App\Http\Controllers\GoogleAuthController;

use App\Http\Controllers\ScheduleWorkerController;
use App\Http\Controllers\SourcingReminderController;

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('app');
})->name('login');

Route::get('/register', function () {
    return view('app');
})->name('register');

Route::get('/forgot-password', function () {
    return view('app');
})->name('password.request');

Route::get('/reset-password/{token}', function () {
    return view('app');
})->name('password.reset');

Route::prefix('api')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:6,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1');
    // google login
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');
   
   
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/user', [UserController::class, 'me']);

        // The search box at the top of every page. Each list it searches checks the user's access itself.
        Route::get('/search', SearchController::class)->middleware('throttle:120,1');

        Route::post('/logout', [AuthController::class, 'logout']);

        // Users. Viewing and updating your own profile needs no permission;
        // UserController checks that case itself.
        Route::get('/users', [UserController::class, 'index'])->middleware('can:read-users');
        Route::post('/users', [UserController::class, 'store'])->middleware('can:create-users');
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::get('/users/{user}/signature', [UserController::class, 'signature']);
        Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update']);
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('can:delete-users');

        // The signed-in user's own signature, saved once to sign with in one click.
        Route::post('/profile/signature', [UserController::class, 'storeOwnSignature']);

        // The signed-in user's own mailbox: their supplier emails go out through it, from their address.
        // Saving and testing sign in to the mail server, so they are rate-limited.
        Route::get('/profile/mail-account', [MailAccountController::class, 'show']);
        Route::put('/profile/mail-account', [MailAccountController::class, 'update'])->middleware('throttle:10,1');
        Route::delete('/profile/mail-account', [MailAccountController::class, 'destroy']);
        Route::post('/profile/mail-account/test', [MailAccountController::class, 'test'])->middleware('throttle:5,1');

        // Roles. "options" is the role picker on the user form; RoleController checks its access.
        Route::get('/roles/options', [RoleController::class, 'options']);
        Route::get('/roles', [RoleController::class, 'index'])->middleware('can:read-roles');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('can:create-roles');
        Route::get('/roles/{role}', [RoleController::class, 'show'])->middleware('can:read-roles');
        Route::match(['put', 'patch'], '/roles/{role}', [RoleController::class, 'update'])->middleware('can:update-roles');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('can:delete-roles');

        // Orders
        Route::get('/orders', [OrderController::class, 'index'])->middleware('can:read-orders');
        Route::post('/orders', [OrderController::class, 'store'])->middleware('can:create-orders');
        // Before /orders/{order}, which would take "sourcing-options" for an order id.
        Route::get('/orders/sourcing-options', [OrderController::class, 'sourcingOptions'])->middleware('can:update-orders');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->middleware('can:read-orders');
        Route::get('/orders/{order}/details', OrderDetailsController::class)->middleware('can:read-orders');
        Route::match(['put', 'patch'], '/orders/{order}', [OrderController::class, 'update'])->middleware('can:update-orders');
        // Every style of the order, to edit them together.
        Route::get('/orders/{order}/styles', [OrderController::class, 'styles'])->middleware('can:read-orders');
        Route::match(['put', 'patch'], '/orders/{order}/styles', [OrderController::class, 'updateStyles'])->middleware('can:update-orders');
        // The fabric mill, down and zipper suppliers and prices, filled in by the merchandiser once the order is created.
        Route::match(['put', 'patch'], '/orders/{order}/sourcing', [OrderController::class, 'updateSourcing'])->middleware('can:update-orders');
        // The freight, duty and other costs, filled in by the merchandiser.
        Route::match(['put', 'patch'], '/orders/{order}/costing', [OrderController::class, 'updateCosting'])->middleware('can:update-orders');
        Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->middleware('can:delete-orders');
        // Only superiors may approve; OrderController::approve checks the role itself.
        Route::patch('/orders/{order}/approve', [OrderController::class, 'approve']);
        Route::get('/orders/{order}/supplier-emails', [OrderSupplierEmailController::class, 'index'])->middleware('can:read-orders');
        Route::post('/orders/{order}/supplier-emails', [OrderSupplierEmailController::class, 'store'])->middleware('can:update-orders');
        // The emails that reached the company mailbox: replies to this order's
        // emails, and those answering no order. "check" reads new ones first;
        // "read" marks one as opened. The controller checks an email belongs
        // to the order (or to none).
        Route::middleware('can:read-orders')->group(function () {
            Route::get('/orders/{order}/supplier-replies', [OrderSupplierReplyController::class, 'index']);
            Route::post('/orders/{order}/supplier-replies/check', [OrderSupplierReplyController::class, 'check']);
            Route::patch('/orders/{order}/supplier-replies/{supplierReply}/read', [OrderSupplierReplyController::class, 'read']);
            Route::get('/orders/{order}/supplier-replies/{supplierReply}/attachments/{index}', [OrderSupplierReplyController::class, 'attachment'])
                ->whereNumber('index');
        });
        // The Email page: every order's sent emails and the whole company
        // mailbox in one place. Same access as each order's email page.
        Route::prefix('mailbox')->middleware('can:read-orders')->group(function () {
            Route::get('/inbox', [MailboxController::class, 'inbox']);
            Route::post('/inbox/check', [MailboxController::class, 'check']);
            Route::patch('/inbox/{supplierReply}/read', [MailboxController::class, 'read']);
            Route::get('/inbox/{supplierReply}/attachments/{index}', [MailboxController::class, 'attachment'])->whereNumber('index');
            // Answering sends an email, which needs the same permission as emailing an order.
            Route::post('/inbox/{supplierReply}/reply', [MailboxController::class, 'reply'])->middleware('can:update-orders');
            Route::get('/sent', [MailboxController::class, 'sent']);
            Route::get('/sent/{supplierEmail}', [MailboxController::class, 'showSent']);
        });

        // A file the buyer sent (image, techpack, sample photo). Files are added
        // and removed with the order itself, through store and update.
        Route::get('/orders/{order}/attachments/{attachment}', [OrderController::class, 'attachment'])
            ->middleware('can:read-orders')
            ->scopeBindings();

        // IE Technical: each order's SMV & CM from IE and fabric consumption from CAD.
        Route::get('/ie-technical', [IeTechnicalController::class, 'index'])->middleware('can:read-ie-technical');
        Route::get('/ie-technical/{order}', [IeTechnicalController::class, 'show'])->middleware('can:read-ie-technical');
        Route::get('/ie-technical/{order}/signature', [IeTechnicalController::class, 'signature'])->middleware('can:read-ie-technical');
        // The order's files, for IE to work from (the same as the order's own file route).
        Route::get('/ie-technical/{order}/attachments/{attachment}', [OrderController::class, 'attachment'])
            ->middleware('can:read-ie-technical')
            ->scopeBindings();
        Route::match(['put', 'patch'], '/ie-technical/{order}', [IeTechnicalController::class, 'update'])->middleware('can:update-ie-technical');

        // CAD: each order's fabric mill, down and zipper suppliers and their prices.
        // "options" is what the add and edit forms pick from; it checks its own access.
        Route::get('/cad', [CadEntryController::class, 'index'])->middleware('can:read-cad');
        Route::get('/cad/options', [CadEntryController::class, 'options']);
        // Beside the add and edit forms: the picked order, its IE values, files
        // and CAD history. They check their own access.
        Route::get('/cad/orders/{order}', [CadEntryController::class, 'orderContext']);
        Route::get('/cad/orders/{order}/attachments/{attachment}', [CadEntryController::class, 'attachment'])->scopeBindings();
        Route::post('/cad', [CadEntryController::class, 'store'])->middleware('can:create-cad');
        Route::get('/cad/{cadEntry}', [CadEntryController::class, 'show'])->middleware('can:read-cad')->whereNumber('cadEntry');
        Route::get('/cad/{cadEntry}/signature', [CadEntryController::class, 'signature'])->middleware('can:read-cad')->whereNumber('cadEntry');
        Route::match(['put', 'patch'], '/cad/{cadEntry}', [CadEntryController::class, 'update'])->middleware('can:update-cad')->whereNumber('cadEntry');
        Route::delete('/cad/{cadEntry}', [CadEntryController::class, 'destroy'])->middleware('can:delete-cad')->whereNumber('cadEntry');

        // Fabric mills: the list the CAD sheet's "Fabric Mill Name" picks from.
        // The CAD form also reads this list, so index checks its own access.
        Route::get('/fabric-mills', [FabricMillController::class, 'index']);
        Route::post('/fabric-mills', [FabricMillController::class, 'store'])->middleware('can:create-fabric-mills');
        Route::get('/fabric-mills/{fabricMill}', [FabricMillController::class, 'show'])->middleware('can:read-fabric-mills');
        Route::match(['put', 'patch'], '/fabric-mills/{fabricMill}', [FabricMillController::class, 'update'])->middleware('can:update-fabric-mills');
        Route::delete('/fabric-mills/{fabricMill}', [FabricMillController::class, 'destroy'])->middleware('can:delete-fabric-mills');

        // Samples: each order's dev sample (how many pieces) and its set submission dates.
        // "options" is what the add and edit forms pick from; it checks its own access.
        Route::get('/samples', [SampleController::class, 'index'])->middleware('can:read-samples');
        Route::get('/samples/options', [SampleController::class, 'options']);
        // Beside the add and edit forms: the picked order, what IE and CAD gave,
        // its files and the sample history. They check their own access.
        Route::get('/samples/orders/{order}', [SampleController::class, 'orderContext']);
        Route::get('/samples/orders/{order}/attachments/{attachment}', [SampleController::class, 'attachment'])->scopeBindings();
        Route::post('/samples', [SampleController::class, 'store'])->middleware('can:create-samples');
        // A submitted sample is shown, changed and deleted by the order's merchant or a
        // super admin (and shown to the sheet's readers): the controller checks.
        Route::get('/samples/{sample}', [SampleController::class, 'show'])->whereNumber('sample');
        Route::match(['put', 'patch'], '/samples/{sample}', [SampleController::class, 'update'])->whereNumber('sample');
        Route::delete('/samples/{sample}', [SampleController::class, 'destroy'])->whereNumber('sample');

        // Buying offices. The order form also reads this list and adds missing
        // names, so index and store check their own access in the controller.
        Route::get('/buying-offices', [BuyingOfficeController::class, 'index']);
        Route::post('/buying-offices', [BuyingOfficeController::class, 'store']);
        Route::get('/buying-offices/{buyingOffice}', [BuyingOfficeController::class, 'show'])->middleware('can:read-buying-offices');
        Route::match(['put', 'patch'], '/buying-offices/{buyingOffice}', [BuyingOfficeController::class, 'update'])->middleware('can:update-buying-offices');
        Route::delete('/buying-offices/{buyingOffice}', [BuyingOfficeController::class, 'destroy'])->middleware('can:delete-buying-offices');

        // Customers. Same as buying offices: index and store check their own access.
        Route::get('/customers', [CustomerController::class, 'index']);
        Route::post('/customers', [CustomerController::class, 'store']);
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->middleware('can:read-customers');
        Route::match(['put', 'patch'], '/customers/{customer}', [CustomerController::class, 'update'])->middleware('can:update-customers');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->middleware('can:delete-customers');

        // Suppliers. The "email suppliers" window on orders also reads this
        // list, so index checks its own access in the controller.
        Route::get('/suppliers', [SupplierController::class, 'index']);
        Route::post('/suppliers', [SupplierController::class, 'store'])->middleware('can:create-suppliers');
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->middleware('can:read-suppliers');
        Route::match(['put', 'patch'], '/suppliers/{supplier}', [SupplierController::class, 'update'])->middleware('can:update-suppliers');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->middleware('can:delete-suppliers');

        // Supplier categories. The supplier form also reads this list and adds
        // missing names, so index and store check their own access.
        Route::get('/supplier-categories', [SupplierCategoryController::class, 'index']);
        Route::post('/supplier-categories', [SupplierCategoryController::class, 'store']);
        Route::get('/supplier-categories/{supplierCategory}', [SupplierCategoryController::class, 'show'])->middleware('can:read-supplier-categories');
        Route::match(['put', 'patch'], '/supplier-categories/{supplierCategory}', [SupplierCategoryController::class, 'update'])->middleware('can:update-supplier-categories');
        Route::delete('/supplier-categories/{supplierCategory}', [SupplierCategoryController::class, 'destroy'])->middleware('can:delete-supplier-categories');

        // Each order's IE and CAD deadline, in days.
        Route::get('/deadlines', [DeadlineController::class, 'index'])->middleware('can:read-deadlines');
        Route::post('/deadlines', [DeadlineController::class, 'store'])->middleware('can:create-deadlines');
        Route::get('/deadlines/{order}', [DeadlineController::class, 'show'])->middleware('can:read-deadlines');
        Route::match(['put', 'patch'], '/deadlines/{order}', [DeadlineController::class, 'update'])->middleware('can:update-deadlines');
        Route::delete('/deadlines/{order}', [DeadlineController::class, 'destroy'])->middleware('can:delete-deadlines');


        // Approval emails. GET "superiors" is the add and edit forms' picker of
        // users with a superior role; it checks its own access. POST adds those
        // users' emails to the list. Both must stay above /approval-email/{approvalEmail}.
        Route::get('/approval-email', [ApprovalEmailController::class, 'index'])->middleware('can:read-approval-email');
        Route::get('/approval-email/superiors', [ApprovalEmailController::class, 'superiors']);
        Route::post('/approval-email/superiors', [ApprovalEmailController::class, 'addSuperiors'])->middleware('can:create-approval-email');
        Route::post('/approval-email', [ApprovalEmailController::class, 'store'])->middleware('can:create-approval-email');
        Route::get('/approval-email/{approvalEmail}', [ApprovalEmailController::class, 'show'])->middleware('can:read-approval-email');
        Route::match(['put', 'patch'], '/approval-email/{approvalEmail}', [ApprovalEmailController::class, 'update'])->middleware('can:update-approval-email');
        Route::delete('/approval-email/{approvalEmail}', [ApprovalEmailController::class, 'destroy'])->middleware('can:delete-approval-email');


        // The Scheduler page: starts and stops "php artisan schedule:work". Super Admin only.
        Route::prefix('scheduler')->middleware('can:super-admin')->group(function () {
            Route::get('/', [ScheduleWorkerController::class, 'show']);
            Route::post('/start', [ScheduleWorkerController::class, 'start']);
            Route::post('/stop', [ScheduleWorkerController::class, 'stop']);
        });

        // The Sourcing Reminders page: when merchandisers are emailed the orders whose sourcing is not complete. Super Admin only.
        Route::prefix('sourcing-reminders')->middleware('can:super-admin')->group(function () {
            Route::get('/', [SourcingReminderController::class, 'show']);
            Route::put('/', [SourcingReminderController::class, 'update']);
            Route::post('/send', [SourcingReminderController::class, 'send']);
        });

        // The Email Templates page: the wording of every email the app sends. Super Admin only.
        Route::prefix('email-templates')->middleware('can:super-admin')->group(function () {
            Route::get('/', [EmailTemplateController::class, 'index']);
            Route::put('/{key}', [EmailTemplateController::class, 'update']);
            Route::post('/{key}/preview', [EmailTemplateController::class, 'preview']);
        });

        Route::get('/permissions', [PermissionController::class, 'index'])->middleware('can:read-roles');
        Route::get('/permissions/by-category', [PermissionController::class, 'byCategory'])->middleware('can:read-roles');
        // The dashboard's cards: users, buyers, and suppliers by category, each for those who may see that list.
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);

        // The dashboard's chart: how many orders wait at each stage.
        Route::get('/dashboard/pending-orders', [DashboardController::class, 'pendingOrders'])->middleware('can:read-orders');
        // The dashboard's order tracker: where each order stands at every department, with its delay or advance.
        Route::get('/dashboard/order-progress', [DashboardController::class, 'orderProgress'])->middleware('can:read-orders');
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/{path}', function () {
        return view('app');
    })->where('path', '^(?!api\/).*$');
});
