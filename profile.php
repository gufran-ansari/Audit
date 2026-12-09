<?php
/**
 * Your profile: name, email, contact number, initials avatar, and password
 * change confirmed with a 7-digit code sent by email.
 */
require __DIR__ . '/app/bootstrap.php';

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Models\User;
use App\Services\AuthService;

(new AuthMiddleware())->handle();
$currentUser = (new AuthService())->user();
$me = (new User())->findById((int) $currentUser['id']);
$csrfToken = CsrfMiddleware::getToken() ?: CsrfMiddleware::generateToken();

$pageTitle = 'Your profile';
$activeNav = 'profile';
$breadcrumbs = [['Home', '/dashboard/'], ['Your profile', null]];
$pageScripts = ['assets/js/profile.js'];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$isSuper = $me['role'] === 'super_admin';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php require __DIR__ . '/templates/layout/head.php'; ?></head>
<body class="antialiased overflow-hidden">
<?php require __DIR__ . '/templates/layout/app-start.php'; ?>

<div class="max-w-5xl">
    <section class="sheet p-6 flex flex-col sm:flex-row sm:items-center gap-5">
        <span class="avatar lg" id="profileAvatar" aria-hidden="true"><?= $e(User::initials($me['name'])) ?></span>
        <div class="min-w-0">
            <h2 class="text-2xl font-bold truncate" id="profileName"><?= $e($me['name']) ?></h2>
            <p class="font-mono text-sm text-gray-500 mt-0.5">@<?= $e($me['username']) ?></p>
            <div class="flex flex-wrap items-center gap-2 mt-3">
                <span class="pill <?= $isSuper ? 'pill-super' : 'pill-user' ?>"><?= $isSuper ? 'Super Admin' : 'User' ?></span>
                <span class="text-xs text-gray-500">Member since <?= $e(date('M Y', strtotime($me['created_at']))) ?></span>
            </div>
        </div>
        <p class="sm:ml-auto text-xs text-gray-500 max-w-[16rem]">Your picture is your initials, taken from your full name.</p>
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mt-5">
        <!-- Account details -->
        <form class="sheet p-6" id="detailsForm" novalidate>
            <p class="eyebrow">Account</p>
            <h3 class="text-lg font-bold mt-1">Personal details</h3>
            <div class="space-y-4 mt-5">
                <div class="field">
                    <label for="p_name">Full name</label>
                    <input id="p_name" name="name" class="input" value="<?= $e($me['name']) ?>" autocomplete="name" required>
                    <p class="err" data-error-for="name" hidden></p>
                </div>
                <div class="field">
                    <label for="p_email">Email</label>
                    <input id="p_email" name="email" type="email" class="input" value="<?= $e($me['email']) ?>" autocomplete="email" required>
                    <p class="hint">Password reset links and verification codes go here.</p>
                    <p class="err" data-error-for="email" hidden></p>
                </div>
                <div class="field">
                    <label for="p_phone">Contact number</label>
                    <input id="p_phone" name="phone" type="tel" class="input" value="<?= $e($me['phone']) ?>" placeholder="+91 98765 43210" autocomplete="tel">
                    <p class="err" data-error-for="phone" hidden></p>
                </div>
                <div class="field">
                    <label for="p_username">Username</label>
                    <input id="p_username" class="input mono bg-gray-50" value="<?= $e($me['username']) ?>" readonly aria-describedby="usernameHint">
                    <p class="hint" id="usernameHint">Only a Super Admin can change usernames.</p>
                </div>
            </div>
            <div class="flex items-center gap-3 mt-6">
                <button type="submit" class="btn btn-primary" id="saveDetailsBtn" disabled>Save changes</button>
                <span class="text-sm text-gray-500" id="detailsStatus" aria-live="polite">No changes</span>
            </div>
        </form>

        <!-- Password -->
        <form class="sheet p-6" id="passwordForm" novalidate>
            <p class="eyebrow">Security</p>
            <h3 class="text-lg font-bold mt-1">Change password</h3>
            <p class="text-sm text-gray-500 mt-1">We'll email a 7-digit code to <span class="font-mono text-ink dark:text-white" id="codeEmail"><?= $e($me['email']) ?></span> to confirm it's you.</p>

            <div id="pwStep1" class="mt-5">
                <button type="button" class="btn btn-ghost" id="sendCodeBtn"><i class="bi bi-envelope"></i>Email me a code</button>
                <p class="err" data-error-for="_send" hidden></p>
            </div>

            <div id="pwStep2" class="space-y-4 mt-5" hidden>
                <div class="field">
                    <label id="codeLabel">Verification code</label>
                    <div class="otp" role="group" aria-labelledby="codeLabel" id="otpBoxes">
                        <?php for ($i = 0; $i < 7; $i++): ?>
                        <input inputmode="numeric" pattern="[0-9]*" maxlength="1" autocomplete="<?= $i === 0 ? 'one-time-code' : 'off' ?>" aria-label="Digit <?= $i + 1 ?>">
                        <?php endfor; ?>
                    </div>
                    <input type="hidden" name="code">
                    <p class="hint" id="codeHint"></p>
                    <p class="err" data-error-for="code" hidden></p>
                </div>
                <div class="field">
                    <label for="current_password">Current password</label>
                    <input id="current_password" name="current_password" type="password" class="input" autocomplete="current-password">
                    <p class="err" data-error-for="current_password" hidden></p>
                </div>
                <div class="field">
                    <label for="new_password">New password</label>
                    <input id="new_password" name="password" type="password" class="input" autocomplete="new-password">
                    <div class="strength"><i id="newPwBar"></i></div>
                    <p class="strength-label" id="newPwLabel"></p>
                    <p class="err" data-error-for="password" hidden></p>
                </div>
                <div class="field">
                    <label for="password_confirmation">Confirm new password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password">
                    <p class="err" data-error-for="password_confirmation" hidden></p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="btn btn-primary" id="changePwBtn">Change password</button>
                    <button type="button" class="text-sm text-indigo-700 hover:underline disabled:text-gray-400 disabled:no-underline" id="resendBtn" disabled>Resend code</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/templates/layout/app-end.php'; ?>
</body>
</html>
