<script>
    window.HOA_CONFIG = window.HOA_CONFIG || {};
    window.HOA_CONFIG.educationalOrganizations = <?php echo json_encode($educational_organizations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    window.HOA_CONFIG.defaults = {
        ...window.HOA_CONFIG.defaults,
        edu_id: <?php echo json_encode($default_edu_id); ?>
    };
</script>
<script src="/js/ed-org-field-edits.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/ed-org-field-edits.js'); ?>"></script>
<script src="/js/ed-org-capture.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/ed-org-capture.js'); ?>"></script>
