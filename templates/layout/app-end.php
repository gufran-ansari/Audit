<?php
/**
 * Closes the app shell. Optional: $pageScripts = ['assets/js/x.js', ...]
 */
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
        </main>
    </div>
</div>

<div id="sidebarOverlay" class="fixed inset-0 bg-black/50 z-40 hidden lg:hidden"></div>
<div class="toast-stack" id="toastStack" aria-live="polite"></div>

<script src="<?= assetUrl('js/ui.js') ?>"></script>
<script src="<?= assetUrl('js/app.js') ?>"></script>
<script src="<?= assetUrl('js/dashboard.js') ?>"></script>
<script src="<?= assetUrl('js/activity.js') ?>"></script>
<?php foreach (($pageScripts ?? []) as $src): ?>
<script src="<?= $e(assetUrl($src)) ?>"></script>
<?php endforeach; ?>
