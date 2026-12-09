<?php
/**
 * Shared <head>. Expects: $pageTitle; optional $csrfToken.
 */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<?php if (!empty($csrfToken)): ?>
<meta name="csrf-token" content="<?= $e($csrfToken) ?>">
<?php endif; ?>
<title><?= $e($pageTitle ?? 'Audit withGufran') ?> · Audit withGufran</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Inter:wght@400;500;600;700&display=swap">
<script>
    // Apply the saved theme before first paint (no white flash in dark mode)
    try { if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark'); } catch (e) {}
</script>
<script src="https://cdn.tailwindcss.com"></script>
<script src="<?= assetUrl('js/tw-config.js') ?>"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= assetUrl('css/styles.css') ?>">
<link rel="stylesheet" href="<?= assetUrl('css/app.css') ?>">
