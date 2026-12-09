<?php
/**
 * Users: every account (Super Admins and Users). Super Admin only.
 */
require __DIR__ . '/app/bootstrap.php';

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;
use App\Services\AuthService;

(new AuthMiddleware())->handle();
(new RoleMiddleware())->superAdmin();

$currentUser = (new AuthService())->user();
$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();

$pageTitle = 'Users';
$activeNav = 'users';
$breadcrumbs = [['Home', '/dashboard/'], ['Users', null]];
$pageActions = '<button type="button" id="addUserBtn" class="btn btn-primary mr-2"><i class="bi bi-person-plus"></i><span class="hidden sm:inline">Add user</span></button>';
$pageScripts = ['assets/js/users.js'];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php require __DIR__ . '/templates/layout/head.php'; ?></head>
<body class="antialiased overflow-hidden">
<?php require __DIR__ . '/templates/layout/app-start.php'; ?>

<div class="max-w-7xl">
    <div class="flex flex-col lg:flex-row lg:items-end gap-4 justify-between">
        <div class="tabs flex-1" role="tablist" aria-label="Filter users" id="userTabs">
            <button class="tab" role="tab" data-tab="all" aria-selected="true">All <span class="count" data-count="total">–</span></button>
            <button class="tab" role="tab" data-tab="super_admin" aria-selected="false">Super Admins <span class="count" data-count="super_admin">–</span></button>
            <button class="tab" role="tab" data-tab="user" aria-selected="false">Users <span class="count" data-count="user">–</span></button>
            <button class="tab" role="tab" data-tab="active" aria-selected="false">Active <span class="count" data-count="active">–</span></button>
            <button class="tab" role="tab" data-tab="inactive" aria-selected="false">Inactive <span class="count" data-count="inactive">–</span></button>
        </div>
        <div class="relative lg:w-72">
            <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" aria-hidden="true"></i>
            <input type="search" id="userSearch" class="input !pl-9" placeholder="Search name, username, email, number" aria-label="Search users">
        </div>
    </div>

    <div class="sheet mt-5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left border-b border-gray-200">
                        <th class="px-4 py-3 eyebrow font-normal">Name</th>
                        <th class="px-4 py-3 eyebrow font-normal hidden md:table-cell">Email</th>
                        <th class="px-4 py-3 eyebrow font-normal hidden lg:table-cell">Contact</th>
                        <th class="px-4 py-3 eyebrow font-normal">Role</th>
                        <th class="px-4 py-3 eyebrow font-normal hidden sm:table-cell">Status</th>
                        <th class="px-4 py-3 eyebrow font-normal hidden lg:table-cell">Projects</th>
                        <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody id="usersBody">
                    <tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Loading users…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create / edit user -->
<div class="modal-backdrop" id="userModal" role="dialog" aria-modal="true" aria-labelledby="userModalTitle">
    <form class="modal" id="userForm" novalidate>
        <div class="flex items-start justify-between px-6 pt-5">
            <div>
                <p class="eyebrow" id="userModalEyebrow">New account</p>
                <h2 class="text-xl font-bold mt-1" id="userModalTitle">Add user</h2>
            </div>
            <button type="button" class="top-btn" data-close aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>
        <input type="hidden" name="id">
        <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="field">
                <label for="f_name">Full name</label>
                <input id="f_name" name="name" class="input" autocomplete="off" required>
                <p class="err" data-error-for="name" hidden></p>
            </div>
            <div class="field">
                <label for="f_username">Username</label>
                <input id="f_username" name="username" class="input mono" autocapitalize="none" spellcheck="false" autocomplete="off" required>
                <p class="hint">Lowercase letters, numbers, dots, dashes.</p>
                <p class="err" data-error-for="username" hidden></p>
            </div>
            <div class="field">
                <label for="f_email">Email</label>
                <input id="f_email" name="email" type="email" class="input" autocomplete="off" required>
                <p class="err" data-error-for="email" hidden></p>
            </div>
            <div class="field">
                <label for="f_phone">Contact number</label>
                <input id="f_phone" name="phone" type="tel" class="input" placeholder="+91 98765 43210" autocomplete="off" required>
                <p class="err" data-error-for="phone" hidden></p>
            </div>
            <div class="field sm:col-span-2">
                <div class="flex items-center justify-between">
                    <label for="f_password">Password</label>
                    <button type="button" id="genPwBtn" class="text-xs font-medium text-indigo-700 hover:underline mb-1.5">Generate password</button>
                </div>
                <div class="relative">
                    <input id="f_password" name="password" type="text" class="input mono !pr-11" autocomplete="new-password">
                    <button type="button" id="togglePwBtn" class="absolute right-1.5 top-1/2 -translate-y-1/2 top-btn" aria-label="Hide password"><i class="bi bi-eye-slash"></i></button>
                </div>
                <div class="strength"><i id="pwStrengthBar"></i></div>
                <p class="strength-label" id="pwStrengthLabel"></p>
                <p class="hint" id="pwHint">At least 8 characters.</p>
                <p class="err" data-error-for="password" hidden></p>
            </div>

            <fieldset class="field sm:col-span-2">
                <legend class="text-[0.8125rem] font-semibold mb-1.5">Role</legend>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <label class="sheet p-3 flex gap-3 cursor-pointer has-[:checked]:border-indigo-600 has-[:checked]:ring-2 has-[:checked]:ring-indigo-100">
                        <input type="radio" name="role" value="user" class="mt-1 text-indigo-600" checked>
                        <span><b class="text-sm">User</b><span class="block text-xs text-gray-500">Sees only the projects you assign, and their reports.</span></span>
                    </label>
                    <label class="sheet p-3 flex gap-3 cursor-pointer has-[:checked]:border-indigo-600 has-[:checked]:ring-2 has-[:checked]:ring-indigo-100">
                        <input type="radio" name="role" value="super_admin" class="mt-1 text-indigo-600">
                        <span><b class="text-sm">Super Admin</b><span class="block text-xs text-gray-500">Sees every project and manages users and settings.</span></span>
                    </label>
                </div>
                <p class="err" data-error-for="role" hidden></p>
            </fieldset>

            <div class="field sm:col-span-2" id="projectAccessField">
                <label>Project access</label>
                <div id="projectChecklist" class="sheet max-h-44 overflow-y-auto divide-y divide-gray-100 text-sm">
                    <p class="px-3 py-2 text-gray-400">Loading projects…</p>
                </div>
                <p class="hint">Super Admins always see every project.</p>
            </div>

            <label class="sm:col-span-2 flex items-center gap-2 text-sm">
                <input type="checkbox" name="status_active" class="w-4 h-4 rounded text-indigo-600" checked>
                Account is active (inactive accounts can't sign in)
            </label>
            <label class="sm:col-span-2 flex items-center gap-2 text-sm" id="notifyRow">
                <input type="checkbox" name="notify" class="w-4 h-4 rounded text-indigo-600">
                Email the user a link to set their own password
            </label>
            <p class="sm:col-span-2 text-sm text-red-700" data-error-for="_form" hidden></p>
        </div>
        <div class="flex items-center justify-end gap-2 px-6 py-4 border-t border-gray-200 bg-gray-50 rounded-b-[14px]">
            <button type="button" class="btn btn-ghost" data-close>Cancel</button>
            <button type="submit" class="btn btn-primary" id="userSubmitBtn">Add user</button>
        </div>
    </form>
</div>

<!-- Delete confirmation -->
<div class="modal-backdrop" id="deleteModal" role="alertdialog" aria-modal="true" aria-labelledby="deleteTitle">
    <div class="modal !max-w-md">
        <div class="px-6 pt-6">
            <h2 class="text-lg font-bold" id="deleteTitle">Delete user?</h2>
            <p class="text-sm text-gray-600 mt-2" id="deleteBody"></p>
        </div>
        <div class="flex justify-end gap-2 px-6 py-4 mt-4 border-t border-gray-200">
            <button type="button" class="btn btn-ghost" data-close>Cancel</button>
            <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete user</button>
        </div>
    </div>
</div>

<script>window.CURRENT_USER_ID = <?= (int) ($currentUser['id'] ?? 0) ?>;</script>
<?php require __DIR__ . '/templates/layout/app-end.php'; ?>
</body>
</html>
