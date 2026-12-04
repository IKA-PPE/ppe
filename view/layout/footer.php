    </main>
    <?php if (!empty($pageJs)): ?>
    <script src="public/asset/js/<?= $pageJs ?>.js?v=2" defer></script>
<?php endif; ?>
    <?php if (class_exists('ExplorerModel') && ExplorerModel::$aCharger): ?>
    <!-- Le serveur n'a pas pu joindre OpenStreetMap : le navigateur charge les restos à sa place -->
    <script id="restos-a-charger" type="application/json"><?= json_encode(ExplorerModel::$aCharger, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <script src="public/asset/js/restos.js?v=1" defer></script>
    <?php endif; ?>
</body>
</html>
