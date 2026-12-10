</section>
<footer class="admin-footer">
    <div class="admin-footer-left">
        <a href="https://eolohosting.com" target="_blank" rel="noopener noreferrer" class="admin-footer-link">
            <span class="admin-footer-dot"></span>
            Eolo Web CMS
        </a>
    </div>
    <div class="admin-footer-right">
        CMS de
        <a href="https://eolohosting.com" target="_blank" rel="noopener noreferrer" class="admin-footer-link">eolohosting.com</a>
        y
        <a href="<?= e(\App\Core\Identity::CO_DEVELOPER_URL) ?>" target="_blank" rel="noopener noreferrer" class="admin-footer-link"><?= e(\App\Core\Identity::CO_DEVELOPER_NAME) ?></a>
    </div>
</footer>
</main>

<script nonce="<?= csp_nonce() ?>">
    // Initialize Lucide Icons
    lucide.createIcons();
</script>
</body>

</html>
