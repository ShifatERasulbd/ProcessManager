import React, { Suspense, lazy } from 'react'
import { AuthBackdrop } from '@/components/auth-backdrop';
import { ForgotPasswordForm } from '@/components/forgotPassword';
import { LoginForm } from '@/components/login-form';
import { RegisterForm } from '@/components/register-form';
import { RequirePermission, RequireSuperAdmin } from '@/components/require-permission';
import { ResetPasswordForm } from '@/components/resetPassword';
import { Toaster } from '@/components/ui/sonner';
import { AppProvider } from '@/context/AppContext';
import AppLayout from '@/layouts/AppLayout';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';

function lazyWithRetry(importer, key) {
    return lazy(async () => {
        const storageKey = `lazy-retry:${key}`;

        try {
            const module = await importer();
            sessionStorage.removeItem(storageKey);
            return module;
        } catch (error) {
            const hasRetried = sessionStorage.getItem(storageKey) === '1';

            if (!hasRetried && error instanceof TypeError) {
                sessionStorage.setItem(storageKey, '1');
                window.location.reload();
                return new Promise(() => {});
            }

            sessionStorage.removeItem(storageKey);
            throw error;
        }
    });
}

const Dashboard = lazyWithRetry(() => import('@/pages/dashboard'), 'dashboard');

// user route
const Users = lazyWithRetry(() => import('@/pages/User/user'), 'users');
const AddUser = lazyWithRetry(() => import('@/pages/User/addUser'), 'users-add');
const EditUser = lazyWithRetry(() => import('@/pages/User/editUser'), 'users-edit');

// role route
const Roles = lazyWithRetry(() => import('@/pages/Role/roles'), 'roles');
const AddRole = lazyWithRetry(() => import('@/pages/Role/addRole'), 'roles-add');
const EditRole = lazyWithRetry(() => import('@/pages/Role/editRole'), 'roles-edit');

// Buying Office
const BuyingOffices = lazyWithRetry(() => import('@/pages/BuyingOffice/buyingOffices'), 'buying-office');
const AddBuyingOffice = lazyWithRetry(() => import('@/pages/BuyingOffice/addBuyingOffice'), 'buying-office-add');
const EditBuyingOffice = lazyWithRetry(() => import('@/pages/BuyingOffice/editBuyingOffice'), 'buying-office-edit');

// customer route
const Customers = lazyWithRetry(() => import('@/pages/Customer/customers'), 'customer');
const AddCustomer = lazyWithRetry(() => import('@/pages/Customer/addCustomer'), 'customer-add');
const EditCustomer = lazyWithRetry(() => import('@/pages/Customer/editCustomer'), 'customer-edit');

// supplier route
const Suppliers = lazyWithRetry(() => import('@/pages/Supplier/suppliers'), 'supplier');
const AddSupplier = lazyWithRetry(() => import('@/pages/Supplier/addSupplier'), 'supplier-add');
const EditSupplier = lazyWithRetry(() => import('@/pages/Supplier/editSupplier'), 'supplier-edit');

// supplier category route: the list the supplier form's "Category" picks from
const SupplierCategories = lazyWithRetry(() => import('@/pages/SupplierCategory/supplierCategories'), 'supplier-category');
const AddSupplierCategory = lazyWithRetry(() => import('@/pages/SupplierCategory/addSupplierCategory'), 'supplier-category-add');
const EditSupplierCategory = lazyWithRetry(() => import('@/pages/SupplierCategory/editSupplierCategory'), 'supplier-category-edit');
const Deadlines = lazyWithRetry(() => import('@/pages/Deadline/deadlines'), 'deadline');
const AddDeadline = lazyWithRetry(() => import('@/pages/Deadline/addDeadline'), 'deadline-add');
const EditDeadline = lazyWithRetry(() => import('@/pages/Deadline/editDeadline'), 'deadline-edit');

// fabric mill route: the list an order's "Fabric Mill Name" picks from
const FabricMills = lazyWithRetry(() => import('@/pages/FabricMill/fabricMills'), 'fabric-mill');
const AddFabricMill = lazyWithRetry(() => import('@/pages/FabricMill/addFabricMill'), 'fabric-mill-add');
const EditFabricMill = lazyWithRetry(() => import('@/pages/FabricMill/editFabricMill'), 'fabric-mill-edit');

// Approval Email
const ApprovalEmail = lazyWithRetry(() => import('@/pages/ApprovalEmail/approvalEmail'), 'approvalEmail');
const AddApprovalEmail = lazyWithRetry(() => import('@/pages/ApprovalEmail/addApprovalEmail'), 'approvalEmail-add');
const EditApprovalEmail = lazyWithRetry(() => import('@/pages/ApprovalEmail/editApprovalEmail'), 'approvalEmail-edit');

// Order route
const Order = lazyWithRetry(()=> import('@/pages/Order/orders'), 'order');
const AddOrder = lazyWithRetry(()=> import('@/pages/Order/addOrder'),'order-add');
const EditOrder = lazyWithRetry(() => import('@/pages/Order/editOrder'), 'order-edit');
const EmailSuppliers = lazyWithRetry(() => import('@/pages/Order/emailSuppliers'), 'order-email-suppliers');
const OrderDetails = lazyWithRetry(() => import('@/pages/Order/orderDetails'), 'order-details');
// The fabric mill, down and zipper suppliers and prices of each style, filled in once the order is created.
const OrderSourcing = lazyWithRetry(() => import('@/pages/Order/orderSourcing'), 'order-sourcing');
const OrderCosting = lazyWithRetry(() => import('@/pages/Order/orderCosting'), 'order-costing');

// IE Technical
const IeTechnical = lazyWithRetry(() => import('@/pages/IeTechnical/ieTechnical'), 'ie-technical');
const EditIeTechnical = lazyWithRetry(() => import('@/pages/IeTechnical/editIeTechnical'), 'ie-technical-edit');

// CAD: the fabric consumption per piece of each order
const CadEntries = lazyWithRetry(() => import('@/pages/Cad/cadEntries'), 'cad');
const AddCadEntry = lazyWithRetry(() => import('@/pages/Cad/addCadEntry'), 'cad-add');
const EditCadEntry = lazyWithRetry(() => import('@/pages/Cad/editCadEntry'), 'cad-edit');

// Sample: dev sample, submission dates, approval status and support needed, by order
const Samples = lazyWithRetry(() => import('@/pages/Sample/samples'), 'sample');
const AddSample = lazyWithRetry(() => import('@/pages/Sample/addSample'), 'sample-add');
const EditSample = lazyWithRetry(() => import('@/pages/Sample/editSample'), 'sample-edit');

// Scheduler: starts "php artisan schedule:work" (Super Admin only)
const Scheduler = lazyWithRetry(() => import('@/pages/Scheduler/scheduler'), 'scheduler');
// Sourcing Reminders: when merchandisers are emailed to fill in their orders' sourcing (Super Admin only)
const SourcingReminders = lazyWithRetry(() => import('@/pages/SourcingReminder/sourcingReminders'), 'sourcing-reminders');
const EmailTemplates = lazyWithRetry(() => import('@/pages/EmailTemplate/emailTemplates'), 'email-templates');

// Email: every sent and received email in one place
const Mailbox = lazyWithRetry(() => import('@/pages/Mailbox/mailbox'), 'mailbox');

function AuthScreen({ children }) {
    return (
        <main className="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-10 text-foreground">
            <div className="w-full max-w-md space-y-5">
                <div className="flex items-center justify-center gap-2 text-sm font-semibold text-slate-900">
                    <span className="inline-flex size-6 items-center justify-center rounded-full border border-slate-900 text-[11px]">A</span>
                    <span>Acme Inc.</span>
                </div>
                {children}
            </div>
        </main>
    );
}


export default function App() {
    return (
        <AppProvider>
            <BrowserRouter>
                <Suspense fallback={<div className="text-center p-10">Loading...</div>}>
                    <Routes>
                        <Route
                            path="/"
                            element={
                                <AuthBackdrop>
                                    <LoginForm />
                                </AuthBackdrop>
                            }
                        />

                        <Route
                            path="/register"
                            element={
                                <AuthScreen>
                                    <RegisterForm />
                                </AuthScreen>
                            }
                        />

                        <Route
                            path="/forgot-password"
                            element={
                                <AuthScreen>
                                    <ForgotPasswordForm />
                                </AuthScreen>
                            }
                        />

                        <Route
                            path="/reset-password/:token"
                            element={
                                <AuthScreen>
                                    <ResetPasswordForm />
                                </AuthScreen>
                            }
                        />

                        <Route element={<AppLayout />}>
                            <Route path="/dashboard" element={<Dashboard />} />

                            {/* email: what the mailbox has received and every email sent to suppliers */}
                            <Route path="/email" element={<RequirePermission permission="read-orders"><Mailbox /></RequirePermission>} />


                            {/* scheduler (Super Admin only) */}
                            <Route path="/scheduler" element={<RequireSuperAdmin><Scheduler /></RequireSuperAdmin>} />
                            <Route path="/sourcing-reminders" element={<RequireSuperAdmin><SourcingReminders /></RequireSuperAdmin>} />
                            <Route path="/email-templates" element={<RequireSuperAdmin><EmailTemplates /></RequireSuperAdmin>} />

                            {/* users (EditUser checks access itself: everyone may edit their own profile) */}
                            <Route path="/users" element={<RequirePermission permission="read-users"><Users /></RequirePermission>} />
                            <Route path="/users/add" element={<RequirePermission permission="create-users"><AddUser /></RequirePermission>} />
                            <Route path="/users/:id/edit" element={<EditUser />} />

                            {/* roles */}
                            <Route path="/roles" element={<RequirePermission permission="read-roles"><Roles /></RequirePermission>} />
                            <Route path="/roles/add" element={<RequirePermission permission="create-roles"><AddRole /></RequirePermission>} />
                            <Route path="/roles/:id/edit" element={<RequirePermission permission="update-roles"><EditRole /></RequirePermission>} />

                            {/* buying offices */}
                            <Route path="/buying-office" element={<RequirePermission permission="read-buying-offices"><BuyingOffices /></RequirePermission>} />
                            <Route path="/buying-office/add" element={<RequirePermission permission="create-buying-offices"><AddBuyingOffice /></RequirePermission>} />
                            <Route path="/buying-office/:id/edit" element={<RequirePermission permission="update-buying-offices"><EditBuyingOffice /></RequirePermission>} />

                            {/* customers */}
                            <Route path="/customer" element={<RequirePermission permission="read-customers"><Customers /></RequirePermission>} />
                            <Route path="/customer/add" element={<RequirePermission permission="create-customers"><AddCustomer /></RequirePermission>} />
                            <Route path="/customer/:id/edit" element={<RequirePermission permission="update-customers"><EditCustomer /></RequirePermission>} />

                            {/* suppliers */}
                            <Route path="/supplier" element={<RequirePermission permission="read-suppliers"><Suppliers /></RequirePermission>} />
                            <Route path="/supplier/add" element={<RequirePermission permission="create-suppliers"><AddSupplier /></RequirePermission>} />
                            <Route path="/supplier/:id/edit" element={<RequirePermission permission="update-suppliers"><EditSupplier /></RequirePermission>} />

                            {/* supplier categories */}
                            <Route path="/supplier-category" element={<RequirePermission permission="read-supplier-categories"><SupplierCategories /></RequirePermission>} />
                            <Route path="/supplier-category/add" element={<RequirePermission permission="create-supplier-categories"><AddSupplierCategory /></RequirePermission>} />
                            <Route path="/supplier-category/:id/edit" element={<RequirePermission permission="update-supplier-categories"><EditSupplierCategory /></RequirePermission>} />
                            <Route path="/deadline" element={<RequirePermission permission="read-deadlines"><Deadlines /></RequirePermission>} />
                            <Route path="/deadline/add" element={<RequirePermission permission="create-deadlines"><AddDeadline /></RequirePermission>} />
                            <Route path="/deadline/:id/edit" element={<RequirePermission permission="update-deadlines"><EditDeadline /></RequirePermission>} />

                            {/* fabric mills */}
                            <Route path="/fabric-mill" element={<RequirePermission permission="read-fabric-mills"><FabricMills /></RequirePermission>} />
                            <Route path="/fabric-mill/add" element={<RequirePermission permission="create-fabric-mills"><AddFabricMill /></RequirePermission>} />
                            <Route path="/fabric-mill/:id/edit" element={<RequirePermission permission="update-fabric-mills"><EditFabricMill /></RequirePermission>} />


                             {/* Approval Email */}
                            <Route path="/approval-email" element={<RequirePermission permission="read-approval-email"><ApprovalEmail /></RequirePermission>} />
                            <Route path="/approval-email/add" element={<RequirePermission permission="create-approval-email"><AddApprovalEmail /></RequirePermission>} />
                            <Route path="/approval-email/:id/edit" element={<RequirePermission permission="update-approval-email"><EditApprovalEmail /></RequirePermission>} />

                            {/* order */}
                            <Route path="/order" element={<RequirePermission permission="read-orders"><Order /></RequirePermission>} />
                            {/* The old Unapproved Order page is now the Pending Approval tab. */}
                            <Route path="/order/unapproved" element={<Navigate to="/order?status=pending" replace />} />
                            <Route path="/order/add" element={<RequirePermission permission="create-orders"><AddOrder /></RequirePermission>} />
                            <Route path="/order/:id" element={<RequirePermission permission="read-orders"><OrderDetails /></RequirePermission>} />
                            <Route path="/order/:id/edit" element={<RequirePermission permission="update-orders"><EditOrder /></RequirePermission>} />
                            <Route path="/order/:id/email-suppliers" element={<RequirePermission permission="update-orders"><EmailSuppliers /></RequirePermission>} />
                            <Route path="/order/:id/sourcing" element={<RequirePermission permission="update-orders"><OrderSourcing /></RequirePermission>} />
                            <Route path="/order/:id/costing" element={<RequirePermission permission="update-orders"><OrderCosting /></RequirePermission>} />

                            {/* IE Technical */}
                            <Route path="/ie-technical" element={<RequirePermission permission="read-ie-technical"><IeTechnical /></RequirePermission>} />
                            <Route path="/ie-technical/:orderId/edit" element={<RequirePermission permission="update-ie-technical"><EditIeTechnical /></RequirePermission>} />

                            {/* CAD */}
                            <Route path="/cad" element={<RequirePermission permission="read-cad"><CadEntries /></RequirePermission>} />
                            <Route path="/cad/add" element={<RequirePermission permission="create-cad"><AddCadEntry /></RequirePermission>} />
                            <Route path="/cad/:id/edit" element={<RequirePermission permission="update-cad"><EditCadEntry /></RequirePermission>} />

                            {/* Sample */}
                            <Route path="/sample" element={<RequirePermission permission="read-samples"><Samples /></RequirePermission>} />
                            <Route path="/sample/add" element={<RequirePermission permission="create-samples"><AddSample /></RequirePermission>} />
                            {/* A submitted sample: its order's merchandiser or a super admin may change it (the page and server check). */}
                            <Route path="/sample/:id/edit" element={<EditSample />} />
                        </Route>
                    </Routes>
                </Suspense>
            </BrowserRouter>
            <Toaster position="top-right" richColors />
        </AppProvider>
    );
}