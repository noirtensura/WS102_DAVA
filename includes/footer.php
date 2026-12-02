<?php
declare(strict_types=1);
if (empty($portalRole) && empty($authPage)): ?>
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-brand">
                <?php require __DIR__ . '/brand.php'; ?>
                <p>Find safe, verified boarding houses and apartments for students and residents across <?= e(DAYON_PROVINCE_LABEL) ?>.</p>
            </div>
            <div class="footer-col">
                <h3>Quick Links</h3>
                <ul class="footer-nav-list">
                    <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
                    <li><a href="<?= e(url(($user['role_name'] ?? '') === 'student' ? 'student/find_housing.php' : 'index.php?browse=all')) ?>">Listings</a></li>
                    <li><a href="<?= e(url('index.php#about')) ?>">About</a></li>
                    <li><a href="<?= e(url('index.php#why-choose-dayon')) ?>">How It Works</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h3>For You</h3>
                <ul class="footer-nav-list">
                    <li><a href="<?= e(url('register.php?role=student')) ?>">For Students</a></li>
                    <li><a href="<?= e(url('register.php?role=landlord')) ?>">List Your Property</a></li>
                    <li><a href="<?= e(url('login.php')) ?>">Sign In</a></li>
                    <li><a href="<?= e(url('login.php?portal=admin')) ?>">Admin Portal</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h3>Quick Search</h3>
                <p>Search verified boarding houses and apartments near any campus, town, or barangay in <?= e(DAYON_PROVINCE) ?>.</p>
                <form class="footer-search-pill" method="get" action="<?= e(url('index.php')) ?>" role="search">
                    <label class="visually-hidden" for="footer-quick-search">Search campus, town, or barangay</label>
                    <input id="footer-quick-search" type="search" name="q" placeholder="Search campus, town, or barangay..." maxlength="100" required>
                    <button type="submit" aria-label="Search listings"><?= icon('send') ?></button>
                </form>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; <?= e(date('Y')) ?> Dayon. All rights reserved.</span>
            <div class="footer-bottom-links">
                <span><?= e(DAYON_PROVINCE_LABEL) ?></span>
            </div>
        </div>
    </div>
</footer>
<?php endif; ?>
<?php if (!empty($portalRole)): ?>
    <dialog class="confirmation-dialog" role="alertdialog" aria-labelledby="confirm-title" aria-describedby="confirm-message" data-confirm-dialog>
        <form method="dialog" data-confirm-form novalidate>
            <h2 id="confirm-title">Confirm this action</h2>
            <p id="confirm-message"></p>
            <div class="confirm-reason-wrap" data-confirm-reason-wrap hidden>
                <label class="form-field" for="confirm-reason-input">
                    <span data-confirm-reason-label>Reason for rejection</span>
                    <textarea id="confirm-reason-input" rows="4" maxlength="2000" placeholder="Explain why this is rejected and what the landlord needs to update..."></textarea>
                </label>
                <p class="confirm-reason-recipient muted" data-confirm-recipient hidden></p>
                <p class="confirm-reason-error" data-confirm-reason-error role="alert" hidden></p>
            </div>
            <div class="actions">
                <button class="button secondary" type="button" value="cancel" data-confirm-cancel>Cancel</button>
                <button class="button danger" type="submit" value="confirm" data-confirm-submit>Confirm</button>
            </div>
        </form>
    </dialog>
    <dialog class="confirmation-dialog unsaved-dialog" role="alertdialog" aria-labelledby="unsaved-title" aria-describedby="unsaved-message" data-unsaved-dialog>
        <form method="dialog" data-unsaved-form>
            <h2 id="unsaved-title">You have unsaved changes</h2>
            <p id="unsaved-message">You entered or changed information on this page. Would you like to save your changes before leaving?</p>
            <div class="actions unsaved-dialog-actions">
                <button class="button secondary" type="button" value="stay" data-unsaved-stay>Keep editing</button>
                <button class="button danger" type="button" value="discard" data-unsaved-discard>Discard &amp; leave</button>
                <button class="button" type="button" value="save" data-unsaved-save>Save changes</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
<?php if (empty($authPage)): ?>
    <button type="button" class="back-to-top" data-back-to-top aria-label="Back to top" title="Back to top" aria-hidden="true" tabindex="-1"><?= icon('arrow-up') ?></button>
<?php endif; ?>
<script src="<?= e(asset_url('assets/js/main.js')) ?>" defer></script>
<?php foreach (($pageScripts ?? []) as $script): ?>
    <script src="<?= e(asset_url($script)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
