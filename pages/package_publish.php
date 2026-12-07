<?php
/*
 * Package & Publish Templates Page
 * 
 * This page handles the final stage of template development:
 * - Template metadata entry and validation
 * - Package creation with proper file inclusion
 * - Template submission for publication
 * - Template library management
 * 
 * Note: This is included by profiler_form.php and shares global JavaScript scope
 */

// Security check - ensure this is included by profiler_form.php
if (!defined('APP_ROOT')) {
    header('HTTP/1.1 403 Forbidden');
    exit('Direct access not allowed');
}
?>

<script defer src="/js/catalog-deployment.js"></script>

<style>
    /* Package & Publish specific styles */
    .package-publish-container {
        padding: 20px;
        max-width: 1200px;
        margin: 0 auto;
    }

    #authorWithdrawalDestination .author-catalog-action {
        width: 100%;
        min-height: 64px;
        margin: 0;
        white-space: normal;
        overflow-wrap: anywhere;
        flex-shrink: 0;
    }

    .template-info-section {
        background: #f8f9fa;
        border: 1px solid #dee2e6;
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 20px;
    }

    .template-metadata-form {
        background: white;
        border: 1px solid #dee2e6;
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 20px;
    }

    .validation-results {
        background: #e9ecef;
        border: 1px solid #ced4da;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 20px;
    }

    .packaging-progress {
        background: #d1ecf1;
        border: 1px solid #bee5eb;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 20px;
    }

    .package-publish-buttons {
        text-align: center;
        padding: 20px 0;
    }

    .template-preview-item {
        border: 1px solid #dee2e6;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 15px;
        background: white;
    }

    .status-indicator {
        display: inline-block;
        width: 12px;
        height: 12px;
        border-radius: 50%;
        margin-right: 8px;
    }

    .status-ready {
        background-color: #28a745;
    }

    .status-warning {
        background-color: #ffc107;
    }

    .status-error {
        background-color: #dc3545;
    }

    .status-pending {
        background-color: #6c757d;
    }

    /* Ensure proper cursor behavior for buttons */
    .btn:not(:disabled) {
        cursor: pointer !important;
    }

    .btn:disabled {
        cursor: not-allowed !important;
    }
</style>

<nav aria-label="Return navigation" style="padding: 8px; text-align: left;">
    <a href="#page_publish" onclick="event.preventDefault(); HOAAuthorPublication.returnToPublish()">← Return to Publish</a>
</nav>
<div class="package-publish-container">
    <!-- Template Selection and Info Section -->
    <div class="template-info-section">
        <h3>📦 Template Ready for Packaging</h3>
        <div id="selectedTemplateInfo">
            <p><em>Select a template from Publish to package it for publication. Test Publish renders test files only; catalog submission is a separate step.</em></p>
        </div>
        <p id="sharedContentPackageWarning" class="alert alert-warning" role="status" hidden></p>
    </div>

    <?php if (APP_ENV === 'development' && (int)($_SESSION['user_type'] ?? 0) === USER_TYPE_ADMIN) { ?>
    <fieldset id="catalogDeploymentControls" style="margin: 20px 0;" hidden>
        <legend style="font-size: 16px;">Publication destination</legend>
        <label style="margin-right: 20px;" data-toggle="tooltip"
            title="Use this computer's development catalog for testing. This does not change the live website.">
            <input type="radio" name="catalogDestination" id="catalogDestinationLocal" value="local" checked>
            Local development catalog
        </label>
        <label data-toggle="tooltip"
            title="Send the packaged template to the live website. You will review and confirm before anything is installed.">
            <input type="radio" name="catalogDestination" id="catalogDestinationLive" value="live" disabled>
            <span id="catalogLiveDestinationLabel">Live website</span>
        </label>
        <p id="catalogDeploymentSetup" style="margin-top: 8px;"></p>
    </fieldset>
    <?php } ?>

    <!-- Template Action Buttons -->
    <div class="template-action-buttons" id="templateActionButtons" style="display: none; margin: 20px 0;">
        <div style="display: inline-block; text-align: center; margin-right: 15px; vertical-align: top;">
            <button id="finalizePublicationInfoBtn" class="dialog-button" onclick="finalizePublicationInfo()"
                style="cursor: pointer;" data-toggle="tooltip"
                title="Review and save the publication properties, such as title and description. Package the template again after making changes.">
                📝 Finalize Publication Info
            </button>
            <div id="finalizeCheckmark" style="visibility: hidden; color: #28a745; font-size: 24px; margin-top: 5px; height: 29px;">✓</div>
        </div>

        <div style="display: inline-block; text-align: center; margin-right: 15px; vertical-align: top;">
            <button id="packageTemplateBtn" class="dialog-button" onclick="packageTemplate()"
                style="cursor: pointer;" data-toggle="tooltip"
                title="Create the package from the current template files and publication properties. This does not publish to either catalog.">
                📦 Package Template
            </button>
            <div id="packageCheckmark" style="visibility: hidden; color: #28a745; font-size: 24px; margin-top: 5px; height: 29px;">✓</div>
        </div>

        <div style="display: inline-flex; gap: 15px; align-items: flex-start; vertical-align: top; max-width: 100%;">
        <div style="text-align: center;">
            <button id="submitPackageBtn" class="dialog-button button-default" onclick="submitPackage()" disabled
                style="cursor: pointer;" data-toggle="tooltip"
                title="<?php echo APP_ENV === 'development'
                    ? 'Install this package in this computer&#039;s development catalog. The live website is not changed.'
                    : 'Submit the prepared package for catalog publication. Read the result to confirm whether its publications are visible.'; ?>">
                📤 <?php echo APP_ENV === 'development' ? 'Publish to Local Catalog' : 'Submit Package'; ?>
            </button>
            <div id="submitCheckmark" data-processing-src="<?php echo $url_path_kit_images ?>processing.gif"
                style="visibility: hidden; color: #28a745; font-size: 14px; margin-top: 5px; min-height: 29px;">✓ Successfully submitted</div>
        </div>
        <?php if (APP_ENV === 'development' && (int)($_SESSION['user_type'] ?? 0) === USER_TYPE_ADMIN) { ?>
        <span id="catalogDeploymentVisibility" hidden>
        <span style="display: inline-block; max-width: 280px;">
            <label data-toggle="tooltip"
                title="Leave unchanged to preserve each publication's visibility; new publications default to shown. Check to hide all publications in this package, or clear to show them all. A mixed mark means visibility is not yet known or differs between publications. Hiding catalog entries does not make their files private.">
                <input type="checkbox" id="catalogDeploymentHidden" aria-describedby="catalogDeploymentVisibilityHelp">
                Don't show in catalog yet
            </label>
            <span id="catalogDeploymentVisibilityHelp" style="display: block; font-size: 13px;"></span>
        </span>
        </span>
        <?php } ?>
        </div>
    </div>

    <?php if (APP_ENV === 'development' && (int)($_SESSION['user_type'] ?? 0) === USER_TYPE_ADMIN) { ?>
    <section id="catalogDeploymentReview" style="padding: 15px; border: 1px solid #dc3545; border-radius: 6px;" hidden>
        <strong>This action changes the live website, not your local catalog.</strong>
        <p id="catalogDeploymentSummary"></p>
        <ul id="catalogDeploymentPublications"></ul>
        <p>Existing publication IDs are preserved. Review catalog visibility beside the publishing button above. Editable source files stay on this Mac.</p>
        <p>To change publication information or rebuild the package, cancel this preparation first.</p>
    </section>
    <div id="catalogDeploymentActions" style="margin-top: 10px;" hidden>
        <button id="catalogDeploymentCancel" type="button" class="dialog-button" data-toggle="tooltip"
            title="Dismiss this preparation without changing the live catalog.">Cancel preparation</button>
        <button id="catalogDeploymentCheckStatus" type="button" class="dialog-button" data-toggle="tooltip"
            title="Check whether this prepared release was published, especially after a lost connection. This does not start another publication." hidden>Check live publication status</button>
        <button id="catalogDeploymentConfirm" type="button" class="dialog-button button-default" data-toggle="tooltip"
            title="Install the reviewed package on the live website and apply the catalog visibility choice shown above. This may replace an existing live package.">Confirm Live Publication</button>
    </div>
    <div id="catalogDeploymentProgress" style="margin: 12px 0;" hidden>
        <label for="catalogDeploymentProgressBar">Live website preparation — upload progress, not publication</label>
        <progress id="catalogDeploymentProgressBar" max="100" style="display: block; width: 100%; height: 16px;"
            aria-describedby="catalogDeploymentProgressText"></progress>
        <div id="catalogDeploymentProgressText" role="status" aria-live="polite"></div>
    </div>
    <p id="catalogDeploymentStatus" role="status" aria-live="polite" style="overflow-wrap: anywhere;"></p>
    <?php } ?>

    <!-- Template Validation Results -->
    <div class="validation-results" id="validationResults" style="display: none;">
        <h4>🔍 Template Validation
            <span id="validationProgress" style="display: none; margin-left: 15px;">
                <span style="color: #007bff;">🔄 Validating...</span>
            </span>
            <span id="validationStatusIndicator" style="margin-left: 15px; font-size: 0.9em; color: #666;">
                Not validated
            </span>
        </h4>
        <div id="validationContent">
            <!-- Validation results will be populated here -->
        </div>
    </div>

    <!-- Packaging Progress -->
    <div class="packaging-progress" id="packagingProgress" style="display: none;">
        <h4>📦 Packaging Progress</h4>
        <div id="packagingContent">
            <!-- Packaging progress will be populated here -->
        </div>
    </div>

    <!-- Template Library Management (for published templates) -->
    <div class="template-info-section" id="templateLibrarySection" style="display: none;">
        <h4>📚 Your Published Templates</h4>
        <div id="publishedTemplatesList">
            <!-- Published templates will be listed here -->
        </div>
    </div>
</div>

<script>
    // Package & Publish JavaScript Functions
    // Note: These functions exist in shared global scope with profiler_form.php

    function setTemplatePackageReadiness(ready) {
        if (window.currentTemplateData) {
            window.currentTemplateData.packageReady = ready;
            if (!ready) {
                window.currentTemplateData.packageRevision = (window.currentTemplateData.packageRevision || 0) + 1;
            }
        }
        document.getElementById('submitPackageBtn').disabled = !ready;
        if (!ready) {
            document.getElementById('packageCheckmark').style.visibility = 'hidden';
            const indicator = document.getElementById('submitCheckmark');
            indicator.textContent = '';
            indicator.style.visibility = 'hidden';
            window.HOACatalogDeployment?.reset();
        }
    }

    async function requestTemplatePackageReadiness(templateName) {
        const response = await hoaFetch('/docs_factory/utilities/package_zip.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams({action: 'packageReadiness', templateName}).toString()
        });
        if (!response.ok) throw new Error('Cannot check the prepared package (HTTP ' + response.status + ').');
        const result = await response.json();
        if (!result.success || typeof result.ready !== 'boolean') {
            throw new Error(result.message || 'Cannot check the prepared package.');
        }
        return result;
    }

    async function restoreTemplatePackageReadiness(templateData) {
        const revision = templateData.packageRevision;
        try {
            const packageStatus = await requestTemplatePackageReadiness(templateData.name);
            if (window.currentTemplateData !== templateData || templateData.packageRevision !== revision) return;
            if (packageStatus.ready) {
                templateData.packageSharedRevision = packageStatus.revision;
                setTemplatePackageReadiness(true);
                const checkmark = document.getElementById('packageCheckmark');
                checkmark.textContent = '✓';
                checkmark.style.color = '#28a745';
                checkmark.style.fontSize = '24px';
                checkmark.style.visibility = 'visible';
                document.getElementById('finalizeCheckmark').style.visibility = 'visible';
            } else {
                setTemplatePackageReadiness(false);
            }
        } catch (error) {
            if (window.currentTemplateData !== templateData || templateData.packageRevision !== revision) return;
            setTemplatePackageReadiness(false);
            const safeError = String(error.message).replace(/[&<>"']/g, (char) =>
                ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));
            showAlert(safeError, 'Package verification failed', 'error');
        }
    }

    function displayPackageSubmissionOutcome(result) {
        if (result?.success) window.HOASharedContent?.refresh();
        const indicator = document.getElementById('submitCheckmark');
        const issues = result?.validation?.issues || [];
        const hasIssues = issues.length > 0 || result?.validation?.valid === false;
        let title;
        let message;
        let type;
        if (!result?.success) {
            title = 'Publication Failed';
            message = result?.error || 'The package could not be submitted to the catalog.';
            type = 'error';
            indicator.textContent = 'Submission failed';
            indicator.style.color = '#dc3545';
        } else if (hasIssues) {
            title = 'Submitted with Validation Issues';
            message = 'Your package was submitted, but its publication information needs attention. ' +
                (issues.length ? issues.join(' ') : 'Metadata validation did not pass.') +
                ' To correct it: open Finalize Publication Info, complete the listed fields, and click Save Publication Properties. ' +
                'Then click Package Template again to include your changes, followed by the publishing button for your selected destination. ' +
                (result.published ? 'The catalog entry is currently enabled.' :
                    'The catalog entry is disabled and is not visible to users. Resubmission preserves that setting; after validation passes, a catalog administrator must enable it.');
            type = 'warning';
            indicator.textContent = 'Submitted — validation issues';
            indicator.style.color = '#856404';
        } else if (!result.published) {
            title = 'Submitted — Not Yet Visible to Users';
            message = result.message || 'Your package was submitted and passed all checks, but is not yet visible to users in Create Documents. Ask a site administrator to enable it in the Template Catalog. You do not need to rebuild or submit the package again.';
            type = 'warning';
            indicator.textContent = 'Submitted — catalog disabled';
            indicator.style.color = '#856404';
        } else {
            indicator.textContent = '✓ Submitted and enabled';
            indicator.style.color = '#28a745';
        }
        if (result?.success && result.warnings?.length) {
            const warnings = result.warnings.join(' ').replace(/[&<>"']/g, (char) =>
                ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));
            title = title || 'Published with a warning';
            message = (message ? message + ' ' : '') + warnings;
            type = 'warning';
            indicator.style.color = '#856404';
        }
        indicator.style.visibility = 'visible';
        if (message) showAlert(message, title, type);
    }

    /**
     * Initialize Package & Publish page with template from Test & Publish
     */
    async function initializePackagePublish(templateData) {
        if (window.HOACatalogDeployment?.isBusy() || window.currentTemplateData?.packageInProgress) {
            showAlert('Wait for packaging or live publication to finish before selecting another template.', 'Publication in progress', 'warning');
            return;
        }
        console.log('🚀 Initializing Package & Publish with template:', templateData);

        if (templateData) {
            window.currentTemplateData = templateData;
            setTemplatePackageReadiness(false);
            disablePackagingButtons();
            updateValidationStatus('not-verified', 'Not validated');
            await window.HOASharedContent?.refresh();
            if (window.currentTemplateData !== templateData) return;
            document.getElementById('finalizeCheckmark').style.visibility = 'hidden';
            // Detect available formats by checking which files exist
            // Extract just the filename without folder path or .md extension
            const fullPath = templateData.path;
            const filenameWithExt = fullPath.includes('/') ? fullPath.split('/').pop() : fullPath;
            const baseFilename = filenameWithExt.replace(/\.md$/i, '');
            const row = document.querySelector(`tr[data-pub-name="${templateData.name}"]`);
            const fixed = row?.dataset.customized === 'false';
            const expressionsDisabled = row?.dataset.customize === 'false';
            const readiness = fixed ? await requestFixedPublicationReadiness(fullPath) : null;
            if (fixed && (!readiness.ready || readiness.customized !== false)) throw new Error(readiness.reason);
            if (!fixed && !expressionsDisabled) await verifyValidationTracking();
            const availableFormats = fixed ? readiness.available_formats.map(format => format.toUpperCase()).join(', ') :
                await detectAvailableFormats(templateData.name, baseFilename);
            if (window.currentTemplateData !== templateData) return;

            // Display template name without underscores for readability
            const displayName = templateData.name.replace(/_/g, ' ');

            // Show template info
            document.getElementById('selectedTemplateInfo').innerHTML = `
            <div class="template-preview-item">
                <h5><span class="status-indicator status-ready"></span>${displayName}</h5>
                <p><strong>Path:</strong> ${templateData.path}</p>
                ${fixed ? '' : `<p><strong>Last Test:</strong> ${templateData.lastTest || 'Not tested'}</p>`}
                <p><strong>${fixed ? 'Available downloads' : 'Formats Tested'}:</strong> ${availableFormats}</p>
            </div>
        `;

            // Show action buttons
            document.getElementById('templateActionButtons').style.display = 'block';

            await window.HOACatalogDeployment?.configure();
            const validate = document.getElementById('validateTemplateButton');
            if (validate) validate.hidden = fixed || expressionsDisabled;
            if (fixed) {
                enablePackagingButtons();
                updateValidationStatus('ready', 'Uploaded downloads verified');
            } else if (expressionsDisabled) {
                enablePackagingButtons();
                updateValidationStatus('ready', 'Customization is disabled; expression validation is not applicable');
            } else if (isTemplateValidated(fullPath)) {
                enablePackagingButtons();
                updateValidationStatus('verified', 'Template verified');
            }
            document.getElementById('submitPackageBtn').disabled = true;
            if (fixed || expressionsDisabled || isTemplateValidated(fullPath)) {
                await restoreTemplatePackageReadiness(templateData);
            }
        }
    }

    /**
     * Validate template for packaging
     * Uses the same validation engine (genDoc2) as Test & Debug
     */
    /**
     * Package & Publish Validation Bridge Function
     * Leverages existing Test & Debug infrastructure from profiler_form.php
     * Uses the same validation engine (genDoc2) as edit.php Test & Debug
     */
    async function validateTemplate() {
        console.log('🔍 Starting Package & Publish template validation...');

        // Show progress indicator
        const progressIndicator = document.getElementById('validationProgress');
        if (progressIndicator) {
            progressIndicator.style.display = 'block';
        }

        try {
            const selection = getLastPublicationSelection();
            const row = selection && document.querySelector(`tr[data-pub-name="${selection.publicationName}"]`);
            if (row?.dataset.customized === 'false') {
                const readiness = await requestFixedPublicationReadiness(selection.selectedMdFile);
                if (!readiness.ready || readiness.customized !== false) throw new Error(readiness.reason);
                enablePackagingButtons();
                updateValidationStatus('ready', 'Uploaded downloads verified');
                return true;
            }
            if (row?.dataset.customize === 'false') {
                enablePackagingButtons();
                updateValidationStatus('ready', 'Customization is disabled; expression validation is not applicable');
                return true;
            }
            // Check if genDoc2 function exists
            if (typeof genDoc2 !== 'function') {
                throw new Error('genDoc2 function not available. Make sure profiler_form.php has loaded properly.');
            }

            // Get the selected template from Test Publish
            const selectedTemplate = getLastSelectedTemplateFromTestPublish();
            console.log('🔍 Template selection result:', selectedTemplate);

            if (!selectedTemplate) {
                showValidationError("⚠️ No template selected from Publish. Select a template and complete its test rendering first.");
                return false;
            }

            console.log('📋 Validating template:', selectedTemplate);

            // Get selected test profile for validation context
            const selectedProfile = getSelectedTestProfile();
            if (!selectedProfile) {
                showValidationError("⚠️ No test profile selected for validation. Please select a test profile in Test Publish.");
                return false;
            }

            console.log('👤 Using test profile for validation:', selectedProfile.displayName || selectedProfile.filename);

            // Extract association ID from test profile for template processing
            const testProfileAssociationID = extractAssociationIdFromProfileFilename(selectedProfile.filename);
            if (!testProfileAssociationID) {
                showValidationError("⚠️ Invalid test profile selected. Please select a valid test profile.");
                return false;
            }

            // Load template content using author ID for file operations
            const templateContent = await loadTemplateContent(selectedTemplate.markdownFile);
            const templateFolderPath = extractTemplateFolderPath(selectedTemplate.markdownFile);

            console.log('📄 Template loaded successfully');
            console.log('📁 Template folder path:', templateFolderPath);

            // Use genDoc2() validation pipeline (same as Test & Debug)
            console.log('🔄 Running template validation using genDoc2()...');
            const validationResult = await genDoc2(templateFolderPath, templateContent, null, {
                isAuthorMode: true,
                selectedProfile: selectedProfile,
                validationMode: true,
                skipProcessing: false // We want full validation including content processing
            });

            console.log('📊 Validation result:', validationResult);

            return await handleValidationResult(validationResult, selectedTemplate);

        } catch (error) {
            console.error('❌ Template validation failed:', error);
            showValidationError(`Validation failed: ${error.message}`);
            return false;
        } finally {
            // Hide progress indicator
            const progressIndicator = document.getElementById('validationProgress');
            if (progressIndicator) {
                progressIndicator.style.display = 'none';
            }
        }
    }

    /**
     * Handle validation results and update UI accordingly
     */
    async function handleValidationResult(result, selectedTemplate) {
        // Check for actual errors even if result.success is true
        // The validation system can return success=true but still have expression errors
        const hasIncludeErrors = result.includeErrors && result.includeErrors.length > 0;
        const hasExpressionErrors = result.expressionErrors && result.expressionErrors.length > 0;
        const hasErrors = result.errors && (
            (Array.isArray(result.errors) && result.errors.length > 0) ||
            (typeof result.errors === 'object' && Object.keys(result.errors).length > 0)
        );

        // Template is only truly valid if success=true AND no actual errors found
        const isActuallyValid = result.success && !hasIncludeErrors && !hasExpressionErrors && !hasErrors;

        console.log('🔍 Validation result analysis:', {
            'result.success': result.success,
            'hasIncludeErrors': hasIncludeErrors,
            'hasExpressionErrors': hasExpressionErrors,
            'hasErrors': hasErrors,
            'isActuallyValid': isActuallyValid,
            'includeErrors': result.includeErrors,
            'expressionErrors': result.expressionErrors,
            'errors': result.errors
        });

        if (isActuallyValid) {
            const templateData = window.currentTemplateData;
            if (!templateData || templateData.name !== selectedTemplate.name ||
                templateData.path !== selectedTemplate.markdownFile) {
                throw new Error('The selected template changed during validation. Validate it again.');
            }
            const templateFolder = selectedTemplate.markdownFile.split('/')[0];
            const included = window.templateIncludedFiles?.get(templateFolder) || new Set();
            const dependencies = Array.from(included, file =>
                resolveValidationIncludePath(templateFolder, file));
            await markTemplateAsValidated(selectedTemplate.markdownFile, dependencies);
            if (window.currentTemplateData !== templateData) return false;
            // Template is truly valid - enable packaging buttons
            console.log('✅ Template validation passed - no errors found');
            showValidationSuccess(selectedTemplate);
            enablePackagingButtons();
            updateValidationStatus('verified', 'Template verified');
            await restoreTemplatePackageReadiness(templateData);
            return true;
        } else {
            // Template has errors - show detailed error info and navigation
            console.log('❌ Template validation failed - errors found:', {
                includeErrors: result.includeErrors,
                expressionErrors: result.expressionErrors,
                errors: result.errors
            });
            showValidationErrors(result, selectedTemplate);
            disablePackagingButtons();
            updateValidationStatus('not-verified', 'Validation failed');
            return false;
        }
    }

    /**
     * Display validation success message
     */
    function showValidationSuccess(selectedTemplate) {
        const resultsContainer = document.getElementById('validationContent');
        const validationResults = document.getElementById('validationResults');
        if (!resultsContainer) return;

        // Show the validation results section
        if (validationResults) {
            validationResults.style.display = 'block';
        }

        const successDisplay = `
            <div class="alert alert-success validation-results" style="background-color: #d4edda; border: 1px solid #c3e6cb; padding: 15px; border-radius: 4px; margin: 10px 0;">
                <h4 style="color: #155724; margin-bottom: 15px;">✅ Template Validation Successful</h4>
                <p style="color: #155724; margin-bottom: 15px;">
                    <strong>${selectedTemplate.name}</strong> has passed all validation checks and is ready for packaging.
                </p>
                <div style="background: #f8f9fa; padding: 12px; border-radius: 4px; margin-top: 10px;">
                    <ul style="margin: 0; padding-left: 20px; color: #155724;">
                        <li>Template structure is valid</li>
                        <li>All expressions evaluate correctly</li>
                        <li>No syntax errors found</li>
                        <li>Ready for packaging and publication</li>
                    </ul>
                </div>
            </div>
        `;

        resultsContainer.innerHTML = successDisplay;
    }

    /**
     * Display detailed validation errors with navigation to fix them
     */
    function showValidationErrors(result, selectedTemplate) {
        const resultsContainer = document.getElementById('validationContent');
        const validationResults = document.getElementById('validationResults');
        if (!resultsContainer) return;

        // Show the validation results section
        if (validationResults) {
            validationResults.style.display = 'block';
        }

        // Build detailed error display
        let errorItemsHtml = '';
        let errorCount = 0;

        // Include errors (direct property)
        if (result.includeErrors && result.includeErrors.length > 0) {
            result.includeErrors.forEach(err => {
                errorItemsHtml += `
                    <li style="margin-bottom: 8px;">
                        <strong style="color: #721c24;">Include Error:</strong> 
                        <code style="background: #f8d7da; padding: 2px 4px; border-radius: 3px;">${err.file}</code> - ${err.message}
                    </li>
                `;
                errorCount++;
            });
        }

        // Expression errors (direct property)
        if (result.expressionErrors && result.expressionErrors.length > 0) {
            result.expressionErrors.forEach((err, index) => {
                errorItemsHtml += `
                    <li style="margin-bottom: 8px;">
                        <strong style="color: #721c24;">Expression Error:</strong> 
                        <code style="background: #f8d7da; padding: 2px 4px; border-radius: 3px;">${err.expression || 'Unknown'}</code> - ${err.message}
                    </li>
                `;
                errorCount++;
            });
        }

        // Check for errors in the general errors object/array
        if (result.errors) {
            if (Array.isArray(result.errors)) {
                // Errors as array
                result.errors.forEach((err, index) => {
                    const errorType = err.type || 'General Error';
                    const errorExpression = err.expression || err.variable || err.code || 'Unknown';
                    const errorMessage = err.message || err.error || String(err);

                    errorItemsHtml += `
                        <li style="margin-bottom: 8px;">
                            <strong style="color: #721c24;">${errorType}:</strong> 
                            <code style="background: #f8d7da; padding: 2px 4px; border-radius: 3px;">${errorExpression}</code> - ${errorMessage}
                        </li>
                    `;
                    errorCount++;
                });
            } else if (typeof result.errors === 'object') {
                // Errors as object - iterate through properties
                Object.keys(result.errors).forEach(key => {
                    const error = result.errors[key];
                    const errorMessage = typeof error === 'string' ? error : (error.message || error.error || String(error));

                    errorItemsHtml += `
                        <li style="margin-bottom: 8px;">
                            <strong style="color: #721c24;">Error:</strong> 
                            <code style="background: #f8d7da; padding: 2px 4px; border-radius: 3px;">${key}</code> - ${errorMessage}
                        </li>
                    `;
                    errorCount++;
                });
            }
        }

        // If no specific errors found but we know there are errors, show generic message
        if (errorCount === 0) {
            errorItemsHtml = `
                <li style="margin-bottom: 8px;">
                    <strong style="color: #721c24;">Validation Error:</strong> 
                    Template validation failed but specific error details could not be parsed.
                    <br>Check the console log for detailed error information.
                </li>
            `;
        }

        const errorDisplay = `
            <div class="alert alert-danger validation-results" style="background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 4px; margin: 10px 0;">
                <h4 style="color: #721c24; margin-bottom: 15px;">⚠️ Template Validation Failed</h4>
                <p style="color: #721c24; margin-bottom: 15px;">
                    <strong>${selectedTemplate.name}</strong> has validation errors that must be fixed before packaging.
                </p>
                
                ${errorItemsHtml}
                
                <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #f5c6cb;">
                    <p style="color: #721c24; font-weight: bold; margin-bottom: 10px;">Next Steps:</p>
                    <ol style="margin: 5px 0; padding-left: 20px; line-height: 1.6; color: #721c24;">
                        <li>Go to <strong>Create Templates</strong> tab</li>
                        <li>Open the template for editing</li>
                        <li>Use <strong>Test & Debug</strong> to fix the errors shown above</li>
                        <li>Return here to re-validate</li>
                    </ol>
                    <button onclick="fixTemplateErrors('${selectedTemplate.markdownFile}', ${JSON.stringify(result.expressionErrors || [])})" 
                            class="btn btn-primary" style="margin-top: 10px;">
                        🔧 Open Template Editor
                    </button>
                </div>
            </div>
        `;

        resultsContainer.innerHTML = errorDisplay;
    }

    /**
     * Display validation error message
     */
    function showValidationError(message) {
        const resultsContainer = document.getElementById('validationContent');
        const validationResults = document.getElementById('validationResults');
        if (!resultsContainer) return;

        // Show the validation results section
        if (validationResults) {
            validationResults.style.display = 'block';
        }

        const errorDisplay = `
            <div class="alert alert-warning validation-results" style="background-color: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 4px; margin: 10px 0;">
                <h4 style="color: #856404; margin-bottom: 10px;">⚠️ Validation Error</h4>
                <p style="color: #856404; margin: 0;">${message}</p>
            </div>
        `;

        resultsContainer.innerHTML = errorDisplay;
    }

    /**
     * Enable packaging buttons after successful validation
     */
    function enablePackagingButtons() {
        // Enable any packaging-related buttons in the Package & Publish interface
        const packageButtons = document.querySelectorAll('.package-action-button');
        packageButtons.forEach(button => {
            if (button.id !== 'validateTemplateButton') { // Don't disable the validate button itself
                button.disabled = button.id === 'submitPackageBtn' && window.currentTemplateData?.packageReady !== true;
                button.classList.remove('disabled');
                button.style.cursor = button.disabled ? 'not-allowed' : 'pointer';
                button.style.opacity = button.disabled ? '0.6' : '1';
            }
        });

        console.log('✅ Packaging buttons enabled');
    }

    /**
     * Disable packaging buttons when validation fails
     */
    function disablePackagingButtons() {
        // Disable packaging-related buttons until validation passes
        const packageButtons = document.querySelectorAll('.package-action-button');
        packageButtons.forEach(button => {
            if (button.id !== 'validateTemplateButton') { // Don't disable the validate button itself
                button.disabled = true;
                button.classList.add('disabled');
                button.style.cursor = 'not-allowed';
                button.style.opacity = '0.6';
            }
        });

        console.log('🔒 Packaging buttons disabled until validation passes');
    }

    /**
     * Update validation status in Package & Publish interface
     */
    function updateValidationStatus(status, message) {
        const validationStatusIndicator = document.getElementById('validationStatusIndicator');
        if (!validationStatusIndicator) return;

        switch (status) {
            case 'verified':
                validationStatusIndicator.innerHTML = '✅ Template verified';
                validationStatusIndicator.style.color = '#28a745';
                break;
            case 'not-verified':
                validationStatusIndicator.innerHTML = '❌ Not validated';
                validationStatusIndicator.style.color = '#dc3545';
                break;
            default:
                validationStatusIndicator.innerHTML = message || 'Not validated';
                validationStatusIndicator.style.color = '#666';
        }
    }

    /**
     * Create template package
     */
    /**
     * Finalize Publication Info
     * Opens the same publication info dialog as on Test Publish page
     */
    function finalizePublicationInfo() {
        console.log('📝 Opening publication info dialog');

        if (!window.currentTemplateData) {
            showAlert('No template selected', 'Please select a template from Publish first.', 'error');
            return;
        }

        const templateName = window.currentTemplateData.name;
        const markdownFile = window.currentTemplateData.path || window.currentTemplateData.markdownFile;

        // Call the same function used on Test Publish page
        if (typeof openPublicationInfoModal === 'function') {
            openPublicationInfoModal(templateName, getFileDetails(markdownFile).fullName);
        } else {
            console.error('openPublicationInfoModal function not available');
            showAlert('Error', 'Publication info dialog not available. Please ensure you are in author mode.', 'error');
        }
    }

    /**
     * Package Template
     * Creates a ZIP package of the template
     */
    async function packageTemplate() {
        if (window.HOACatalogDeployment?.isBusy() || window.currentTemplateData?.packageInProgress) {
            showAlert('Wait for the current packaging or live publication request to finish.', 'Publication in progress', 'warning');
            return;
        }
        setTemplatePackageReadiness(false);
        console.log('📦 ========== PACKAGE TEMPLATE START ==========');
        console.log('📦 Step 1: Checking template data...');

        if (!window.currentTemplateData) {
            console.error('❌ No template data available');
            showAlert('No template selected', 'Please select a template from Publish first.', 'error');
            return;
        }

        const templateName = window.currentTemplateData.name;
        const templatePath = window.currentTemplateData.path || window.currentTemplateData.markdownFile;
        const templateData = window.currentTemplateData;
        const revision = templateData.packageRevision;
        templateData.packageInProgress = true;
        const packageButton = document.getElementById('packageTemplateBtn');
        const finalizeButton = document.getElementById('finalizePublicationInfoBtn');
        const packageDisabled = packageButton.disabled;
        const finalizeDisabled = finalizeButton.disabled;
        packageButton.disabled = true;
        finalizeButton.disabled = true;
        console.log('✅ Template data found:', {
            templateName,
            templatePath
        });

        // Show processing animation
        console.log('📦 Step 2: Showing processing animation...');
        const packageCheckmark = document.getElementById('packageCheckmark');
        packageCheckmark.innerHTML = '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-top: 5px;">';
        packageCheckmark.style.visibility = 'visible';
        console.log('✅ Processing animation displayed');

        try {
            const sharedRevision = await window.HOASharedContent.reviewRevision(templateName);
            const sourceResponse = await hoaFetch('/docs_factory/utilities/package_zip.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'listCoverSources', templateName }).toString()
            });
            if (!sourceResponse.ok) throw new Error('Cannot load the publication cover sources.');
            const sourceResult = await sourceResponse.json();
            if (!sourceResult.success || !Array.isArray(sourceResult.sources)) {
                throw new Error(sourceResult.message || 'Cannot load the publication cover sources.');
            }
            const coverPatches = {};
            for (const source of sourceResult.sources) {
                if (typeof source.path !== 'string' || typeof source.content !== 'string'
                    || typeof source.sha256 !== 'string' || Object.prototype.hasOwnProperty.call(coverPatches, source.path)) {
                    throw new Error('Invalid publication cover source.');
                }
                const svg = new DOMParser().parseFromString(source.content, 'image/svg+xml');
                const editor = new HOACoverEditor();
                editor.actions = HOACreateCoverEditorActions(editor);
                try {
                    coverPatches[source.path] = {
                        sha256: source.sha256,
                        patches: await editor.actions.prepareReusableCoverPatches(svg)
                    };
                } finally {
                    editor.dispose();
                }
            }
            if (window.currentTemplateData !== templateData || templateData.packageRevision !== revision) {
                throw new Error('The template selection or publication properties changed while packaging. Click Package Template again before publishing.');
            }
            // Create package using existing infrastructure
            console.log('📦 Step 3: Sending package creation request to backend...');
            console.log('📤 Request URL: /docs_factory/utilities/package_zip.php');
            console.log('📤 Request body:', {
                action: 'createPackage',
                templateName,
                templatePath
            });

            const response = await hoaFetch('/docs_factory/utilities/package_zip.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'createPackage', templateName, templatePath,
                    coverPatches: JSON.stringify(coverPatches)
                }).toString()
            });

            console.log('📦 Step 4: Received response from backend');
            console.log('📥 Response status:', response.status, response.statusText);
            console.log('📥 Response ok:', response.ok);

            if (response.ok) {
                console.log('📦 Step 5: Parsing JSON response...');
                const result = await response.json();
                console.log('📥 Parsed result:', result);

                if (result.success === true) {
                    if (await window.HOASharedContent.reviewRevision(templateName) !== sharedRevision) {
                        throw new Error('Shared content changed while packaging. Click Package Template again before publishing.');
                    }
                    if (window.currentTemplateData !== templateData || templateData.packageRevision !== revision) {
                        throw new Error('The template selection or publication properties changed while packaging. Click Package Template again before publishing.');
                    }
                    console.log('✅ Package created successfully!');
                    console.log('📦 Package file:', result.packageFile);

                    // Replace processing animation with checkmark
                    packageCheckmark.innerHTML = '✓';
                    packageCheckmark.style.color = '#28a745';
                    packageCheckmark.style.fontSize = '24px';
                    document.getElementById('finalizeCheckmark').style.visibility = 'visible';
                    templateData.packageSharedRevision = sharedRevision;
                    setTemplatePackageReadiness(true);
                    console.log('✅ Checkmark displayed');
                    console.log('📦 ========== PACKAGE TEMPLATE SUCCESS ==========');
                } else {
                    console.error('❌ Backend reported failure:', result.message);
                    // Hide processing animation on error
                    packageCheckmark.style.visibility = 'hidden';
                    packageCheckmark.innerHTML = '✓';
                    showAlert(result.message || 'Failed to create package', 'Package Error', 'error');
                    console.log('📦 ========== PACKAGE TEMPLATE FAILED ==========');
                }
            } else {
                console.error('❌ HTTP response not OK:', response.status, response.statusText);
                // Hide processing animation on error
                packageCheckmark.style.visibility = 'hidden';
                packageCheckmark.innerHTML = '✓';
                showAlert('Failed to communicate with packaging service', 'Package Error', 'error');
                console.log('📦 ========== PACKAGE TEMPLATE FAILED ==========');
            }
        } catch (error) {
            console.error('❌ Exception during package creation:', error);
            console.error('❌ Error stack:', error.stack);
            // Hide processing animation on error
            packageCheckmark.style.visibility = 'hidden';
            packageCheckmark.innerHTML = '✓';
            showAlert(error.message || 'An error occurred while creating the package', 'Package Error', 'error');
            console.log('📦 ========== PACKAGE TEMPLATE EXCEPTION ==========');
        } finally {
            templateData.packageInProgress = false;
            if (window.currentTemplateData === templateData) {
                packageButton.disabled = packageDisabled;
                finalizeButton.disabled = finalizeDisabled;
            }
        }
    }

    /**
     * Submit Package
     * Sends email submission to service team
     */
    async function submitPackage() {
        if (window.currentTemplateData?.packageReady !== true || window.currentTemplateData.packageInProgress) {
            showAlert('Click Package Template and wait for its green check mark before publishing to either catalog.', 'Package Required', 'warning');
            return;
        }
        try {
            const templateData = window.currentTemplateData;
            const revision = templateData.packageRevision;
            const packageStatus = await requestTemplatePackageReadiness(templateData.name);
            if (window.currentTemplateData !== templateData || templateData.packageRevision !== revision || !templateData.packageReady) return;
            if (!packageStatus.ready) {
                setTemplatePackageReadiness(false);
                showAlert(packageStatus.reason || 'The package is no longer current. Click Package Template again.', 'Package out of date', 'warning');
                return;
            }
            const sharedRevision = await window.HOASharedContent.reviewRevision(templateData.name);
            if (window.currentTemplateData !== templateData || templateData.packageRevision !== revision || !templateData.packageReady) return;
            if (sharedRevision !== templateData.packageSharedRevision) {
                setTemplatePackageReadiness(false);
                showAlert('Shared content changed after packaging. Click Package Template again before publishing.', 'Package out of date', 'warning');
                return;
            }
        } catch (error) {
            setTemplatePackageReadiness(false);
            const safeError = String(error.message).replace(/[&<>"']/g, (char) =>
                ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));
            showAlert('Could not verify the package: ' + safeError, 'Package verification failed', 'error');
            return;
        }
        if (document.getElementById('catalogDestinationLive')?.checked) {
            if (!window.HOACatalogDeployment) {
                showAlert('Remote publishing controls could not be loaded. Reload the page before publishing.', 'Publishing Unavailable', 'error');
                return;
            }
            await window.HOACatalogDeployment.prepare();
            return;
        }
        document.getElementById('submitCheckmark').style.visibility = 'hidden';
        console.log('📤 ========== SUBMIT PACKAGE START ==========');
        console.log('📤 Step 1: Checking template data...');

        if (!window.currentTemplateData) {
            console.error('❌ No template data available');
            showAlert('No template selected', 'Please select a template from Publish first.', 'error');
            return;
        }

        const templateName = window.currentTemplateData.name;
        const authorId = window.HOA_CONFIG?.session?.authorId || window.HOA_CONFIG?.session?.uid || '1';
        let requiresAdminSubmission = false;
        let authorEmail = '';
        let packageZipPath = '';
        let packageZipName = '';
        console.log('✅ Template data found:', {
            templateName,
            authorId
        });

        try {
            const indicator = document.getElementById('submitCheckmark');
            indicator.innerHTML = '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24" height="24" alt="Submitting package" style="vertical-align: middle;">';
            indicator.style.visibility = 'visible';

            // Step 1: Check author privileges
            console.log('📤 Step 2: Verifying author privileges...');
            const authFormData = new FormData();
            authFormData.append('authorId', authorId);

            const authResponse = await hoaFetch('/docs_factory/utilities/check_author_privileges.php', {
                method: 'POST',
                body: authFormData
            });

            console.log('📥 Auth check response status:', authResponse.status, authResponse.statusText);

            if (authResponse.ok) {
                const authResult = await authResponse.json();
                console.log('📥 Auth check result:', authResult);

                if (!authResult.authorized) {
                    console.warn('⚠️ User is not approved for direct publishing; package will be emailed to admin instead.');
                    requiresAdminSubmission = true;
                }
                console.log('✅ Author privileges verified');
            } else {
                console.error('❌ Failed to verify author privileges');
                showAlert('Unable to verify author privileges.',
                    'Authorization check failed',
                    'error');
                console.log('📤 ========== SUBMIT PACKAGE FAILED (AUTH CHECK FAILED) ==========');
                return;
            }

            // Step 2: Verify the package file exists
            console.log('📤 Step 3: Verifying package file exists...');
            const expectedZipFile = authorId + '_' + templateName + '.zip';
            console.log('📤 Expected zip file name:', expectedZipFile);

            // Check if package file exists before submitting
            console.log('📤 Step 4: Checking file existence via backend...');
            const checkFormData = new FormData();
            checkFormData.append('action', 'fileExists');
            checkFormData.append('filename', expectedZipFile);
            checkFormData.append('authorId', authorId);

            const checkResponse = await hoaFetch('/docs_factory/utilities/package_zip.php', {
                method: 'POST',
                body: checkFormData
            });

            console.log('📥 File check response status:', checkResponse.status, checkResponse.statusText);

            if (checkResponse.ok) {
                const checkResult = await checkResponse.json();
                console.log('📥 File check result:', checkResult);

                if (!checkResult.exists) {
                    console.error('❌ Package incomplete:', expectedZipFile);

                    // Build detailed error message based on what's missing
                    let missingItems = [];
                    if (!checkResult.zipExists) {
                        missingItems.push(`zip file "${expectedZipFile}"`);
                    }
                    if (!checkResult.folderExists) {
                        missingItems.push(`package folder "${authorId}_${templateName}"`);
                    }

                    const missingText = missingItems.join(' and ');
                    showAlert(`The ${missingText} does not exist. Please create the package first using <em>Package Template</em> button.`,
                        'Package incomplete',
                        'error');
                    console.log('📤 ========== SUBMIT PACKAGE FAILED (INCOMPLETE PACKAGE) ==========');
                    return;
                }
                console.log('✅ Package verified complete (zip and folder exist)');
                packageZipPath = checkResult.zipPath || '';
                packageZipName = expectedZipFile;
            } else {
                console.warn('⚠️ Could not verify file existence, proceeding anyway...');
            }

            if (requiresAdminSubmission) {
                console.log('📤 Step 4: Resolving sender email from profile...');
                try {
                    const userInfoResponse = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                        method: 'POST',
                        body: new URLSearchParams({
                            action: 'getUserInfo'
                        })
                    });

                    if (userInfoResponse.ok) {
                        const userInfoResult = await userInfoResponse.json();
                        authorEmail = String(userInfoResult?.data?.email_author || '').trim();
                    }
                } catch (e) {
                    console.warn('⚠️ Could not load profile email for admin submission:', e);
                }

                if (!authorEmail) {
                    authorEmail = String(HOA_CONFIG?.session?.loginEmail || HOA_CONFIG?.session?.userEmail || '').trim();
                }

                if (!authorEmail) {
                    showAlert('Unable to determine the sender email from your profile.', 'Package Submission Failed', 'error');
                    console.log('📤 ========== ADMIN SUBMISSION FAILED (MISSING EMAIL) ==========');
                    return;
                }

                console.log('📤 Step 5: Emailing package ZIP to admin for review...');
                const adminFormData = new FormData();
                adminFormData.append('action', 'submitPackageToAdmin');
                adminFormData.append('templateName', templateName);
                adminFormData.append('authorEmail', authorEmail);
                adminFormData.append('zipPath', packageZipPath);
                adminFormData.append('zipLabel', packageZipName);

                const adminResponse = await hoaFetch('/docs_factory/utilities/submit_package_to_admin.php', {
                    method: 'POST',
                    body: adminFormData
                });

                if (!adminResponse.ok) {
                    throw new Error('Failed to send package ZIP to admin');
                }

                const adminResult = await adminResponse.json();
                if (!adminResult.success) {
                    throw new Error(adminResult.message || 'Failed to send package ZIP to admin');
                }

                showAlert(
                    'Your package was created and emailed to the administrator for review.',
                    'Package Submitted',
                    'success'
                );
                document.getElementById('finalizeCheckmark').style.visibility = 'visible';
                document.getElementById('packageCheckmark').style.visibility = 'visible';
                document.getElementById('submitCheckmark').textContent = '✓ Submitted for review';
                document.getElementById('submitCheckmark').style.color = '#28a745';
                document.getElementById('submitCheckmark').style.visibility = 'visible';
                console.log('📤 ========== ADMIN PACKAGE SUBMISSION SUCCESS ==========');
                return;
            }

            // Step 3: Check if publication already exists for this author
            console.log('📤 Step 5: Checking for existing publication...');
            const existingCheckFormData = new FormData();
            existingCheckFormData.append('action', 'checkExistingPublication');
            existingCheckFormData.append('csrf', window.HOA_AUTHOR_CATALOG_CSRF);
            existingCheckFormData.append('authorId', authorId);
            existingCheckFormData.append('templateName', templateName);

            const existingCheckResponse = await hoaFetch('/docs_factory/utilities/publish_to_catalog.php', {
                method: 'POST',
                body: existingCheckFormData
            });

            if (existingCheckResponse.ok) {
                const existingCheckResult = await existingCheckResponse.json();
                console.log('📥 Existing publication check result:', existingCheckResult);

                if (existingCheckResult.exists) {
                    const publicationFolderExists = existingCheckResult.folderExists !== false;

                    if (!publicationFolderExists) {
                        console.warn('⚠️ Publication record exists but destination folder is missing. Rebuilding without overwrite prompt.');
                        console.log('📁 Missing destination path:', existingCheckResult.destPath || '(unknown)');
                    } else {
                        console.warn('⚠️ Publication already exists:', existingCheckResult.publicationTitle);

                        // Show confirmation dialog
                        const dialogMsgRaw = `<p>You have already published a template with this title".</p>
                                 <p>Do you want to overwrite it with the current version?</p>`;

                        // Evaluate any template expressions (e.g., {assn_name}) using shared evaluators if available
                        const dialogMsg = await (async () => {
                            try {
                                if (typeof evalExpressions === 'function') {
                                    const evaluated = await evalExpressions(null, 'package_publish overwrite dialog', dialogMsgRaw);
                                    if (typeof evaluated === 'string') return evaluated;
                                    if (evaluated && typeof evaluated === 'object' && evaluated.result) return evaluated.result;
                                }
                                if (typeof evalExpressionsSync === 'function') {
                                    return evalExpressionsSync(null, 'package_publish overwrite dialog', dialogMsgRaw);
                                }
                            } catch (e) {
                                console.warn('⚠️ Dialog expression evaluation failed, using raw message', e);
                            }
                            return dialogMsgRaw;
                        })();

                        const confirmed = await new Promise((resolve) => {
                            // Create temporary global functions for dialog buttons
                            const overwriteFuncName = 'tempOverwritePublication_' + Date.now();
                            const cancelOverwriteFuncName = 'tempCancelOverwrite_' + Date.now();

                            window[overwriteFuncName] = function(event) {
                                closeDialog();
                                resolve(true);
                                delete window[overwriteFuncName];
                                delete window[cancelOverwriteFuncName];
                            };

                            window[cancelOverwriteFuncName] = function(event) {
                                closeDialog();
                                resolve(false);
                                delete window[overwriteFuncName];
                                delete window[cancelOverwriteFuncName];
                            };

                            showDialog({
                                modal: true,
                                title: 'Publication Already Exists',
                                dialogMsg,
                                buttons: [{
                                        text: 'Cancel',
                                        class: 'dialog-button',
                                        onClick: `${cancelOverwriteFuncName}(event)`
                                    },
                                    {
                                        text: 'Overwrite',
                                        class: 'dialog-button button-default',
                                        onClick: `${overwriteFuncName}(event)`
                                    }
                                ]
                            });
                        });

                        if (!confirmed) {
                            console.log('📤 User cancelled overwrite');
                            console.log('📤 ========== SUBMIT PACKAGE CANCELLED ==========');
                            return;
                        }

                        console.log('✅ User confirmed overwrite');
                    }
                }
            }

            // Step 4: Publish to catalog FIRST (before email)
            console.log('📤 Step 6: Publishing template to catalog...');
            let publishResult = null;
            let publicationSuccess = false;
            let publicationMessage = '';

            try {
                const publishFormData = new FormData();
                publishFormData.append('action', 'publishToCatalog');
                publishFormData.append('csrf', window.HOA_AUTHOR_CATALOG_CSRF);
                publishFormData.append('authorId', authorId);
                publishFormData.append('templateName', templateName);

                console.log('📤 Sending publication request to backend...');
                console.log('📤 Request URL: /docs_factory/utilities/publish_to_catalog.php');

                const publishResponse = await hoaFetch('/docs_factory/utilities/publish_to_catalog.php', {
                    method: 'POST',
                    body: publishFormData
                });

                console.log('📥 Publication response status:', publishResponse.status, publishResponse.statusText);

                if (publishResponse.ok) {
                    publishResult = await publishResponse.json();
                    console.log('📥 Publication result:', publishResult);

                    if (publishResult.success) {
                        publicationSuccess = true;
                        console.log('✅ Template published to catalog successfully!');

                        publicationMessage = publishResult.message;
                    } else {
                        console.error('❌ Publication to catalog failed:', publishResult.error);
                        publicationMessage = 'Publication to catalog failed: ' + publishResult.error;
                    }
                } else {
                    console.error('❌ Publication request failed with status:', publishResponse.status);
                    publicationMessage = 'Publication request failed with HTTP status ' + publishResponse.status;
                }
            } catch (publishError) {
                console.error('❌ Exception during catalog publication:', publishError);
                publicationMessage = 'Publication encountered an error: ' + publishError.message;
            }

            displayPackageSubmissionOutcome(publishResult || { success: false, error: publicationMessage });

            if (publicationSuccess && !requiresAdminSubmission) {
                console.log('📤 Step 6: Sending self-publish notice to admin...');
                try {
                    const selfPublishFormData = new FormData();
                    selfPublishFormData.append('action', 'selfPublishNotice');
                    selfPublishFormData.append('authorId', authorId);
                    selfPublishFormData.append('publicationName', templateName);

                    const selfPublishResponse = await hoaFetch('/docs_factory/utilities/submit_self_publish_to_admin.php', {
                        method: 'POST',
                        body: selfPublishFormData
                    });

                    if (!selfPublishResponse.ok) {
                        throw new Error('Failed to send self-publish notice to admin');
                    }

                    const selfPublishResult = await selfPublishResponse.json();
                    if (!selfPublishResult.success) {
                        throw new Error(selfPublishResult.message || 'Failed to send self-publish notice to admin');
                    }

                    console.log('✅ Self-publish notice sent to admin');
                } catch (selfPublishError) {
                    console.warn('⚠️ Self-publish admin notice failed:', selfPublishError);
                }
            }

            // Step 5: Send email notification with publication results
            console.log('📤 Step 7: Sending notification email with publication results...');
            const formData = new FormData();
            formData.append('action', 'submitTemplate');
            formData.append('templateName', templateName);
            formData.append('authorId', authorId);
            formData.append('publicationSuccess', publicationSuccess ? 'true' : 'false');
            formData.append('publicationMessage', publicationMessage);

            console.log('📤 Email data:', {
                action: 'submitTemplate',
                templateName,
                authorId,
                publicationSuccess,
                publicationMessage
            });

            console.log('📤 Step 8: Sending email request to backend...');
            console.log('📤 Request URL: /docs_factory/utilities/submit_template.php');
            const response = await hoaFetch('/docs_factory/utilities/submit_template.php', {
                method: 'POST',
                body: formData
            });

            console.log('📤 Step 9: Received email response from backend');
            console.log('📥 Response status:', response.status, response.statusText);
            console.log('📥 Response ok:', response.ok);

            if (response.ok) {
                console.log('📤 Step 10: Parsing JSON response...');
                const result = await response.json();
                console.log('📥 Parsed result:', result);

                if (result.success) {
                    console.log('✅ Email notification sent successfully!');

                    console.log('📤 Step 11: Displaying success indicators...');

                    // Show all checkmarks - submission requires all previous steps
                    document.getElementById('finalizeCheckmark').style.visibility = 'visible';
                    document.getElementById('packageCheckmark').style.visibility = 'visible';
                    console.log('✅ All checkmarks displayed');

                    if (<?php echo APP_ENV === 'production' ? 'true' : 'false'; ?> && publicationSuccess && publishResult.published && publishResult.validation?.valid !== false) confetti({
                        particleCount: 150,
                        spread: 90,
                        origin: {
                            y: 0.6
                        },
                        zIndex: 1060 // Display above Bootstrap modals (z-index: 1050)
                    });
                    console.log('📤 ========== SUBMIT PACKAGE SUCCESS ==========');
                } else {
                    console.error('❌ Backend reported email failure:', result.message);
                    showAlert(
                        (publicationSuccess ? 'Template published to catalog but email notification failed: ' : 'Publication failed and email notification also failed: ') +
                        (result.message || 'Unknown error'),
                        'Email Notification Failed',
                        publicationSuccess ? 'warning' : 'error'
                    );
                    console.log('📤 ========== EMAIL NOTIFICATION FAILED ==========');
                }
            } else {
                console.error('❌ HTTP response not OK:', response.status, response.statusText);
                showAlert(
                    (publicationSuccess ? 'Template published to catalog but email notification failed with HTTP status ' : 'Publication failed and email notification also failed with HTTP status ') +
                    response.status,
                    'Email Notification Failed',
                    publicationSuccess ? 'warning' : 'error'
                );
                console.log('📤 ========== EMAIL NOTIFICATION FAILED ==========');
            }
        } catch (error) {
            console.error('❌ Exception during submission:', error);
            console.error('❌ Error stack:', error.stack);
            showAlert('Submission Error', 'An error occurred while submitting the package', 'error');
            console.log('📤 ========== SUBMIT PACKAGE EXCEPTION ==========');
        } finally {
            const indicator = document.getElementById('submitCheckmark');
            if (indicator.querySelector('img')) {
                indicator.textContent = '';
                indicator.style.visibility = 'hidden';
            }
        }
    }

    /**
     * Handle template transition from Test & Publish
     */
    function receiveTemplateFromTestPublish(templateData) {
        console.log('📦 Receiving template from Test & Publish:', templateData);

        // Initialize this page with the template data
        initializePackagePublish(templateData);

        // Show success message
        showAlert({
            title: 'Ready to Package',
            message: `Template "${templateData.name}" is ready for packaging and publication.`,
            type: 'info'
        });
    }

    /**
     * Create HTML ZIP package with all dependencies
     * This function handles the complex requirement for HTML files that need:
     * - The HTML file itself
     * - html_dependencies_*_files/ folder (R/RMarkdown dependencies)
     * - css-md/ folder (local CSS files)
     * - images-md/ folder (local images)
     */
    async function createHtmlZipPackage(htmlFile, templatePath, assn_ID) {
        console.log('📦 Creating HTML ZIP package for:', htmlFile);

        try {
            const formData = new FormData();
            formData.append('action', 'createHtmlZipPackage');
            formData.append('assn_ID', assn_ID);
            formData.append('htmlFile', htmlFile);
            formData.append('templatePath', templatePath);

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                console.log('✅ HTML ZIP package created:', result.zipFile);

                // Trigger download
                const downloadLink = document.createElement('a');
                downloadLink.href = result.downloadUrl;
                downloadLink.download = result.zipFilename;
                document.body.appendChild(downloadLink);
                downloadLink.click();
                document.body.removeChild(downloadLink);

                // Show success message with cleanup notice
                showAlert({
                    title: '📦 HTML Package Downloaded',
                    message: `
                    <p>Complete HTML package created and downloaded:</p>
                    <ul>
                        <li>HTML file with all formatting</li>
                        <li>Dependencies folder (CSS, JS, resources)</li>
                        <li>CSS-MD folder (local stylesheets)</li>
                        <li>Images-MD folder (local images)</li>
                    </ul>
                    <p><small>⏰ Temporary files will be deleted after 5 minutes to recover space.</small></p>
                `,
                    type: 'success'
                });

                return result;

            } else {
                throw new Error(result.error || 'Failed to create HTML package');
            }

        } catch (error) {
            console.error('❌ HTML ZIP package creation failed:', error);

            showAlert({
                title: 'Package Creation Failed',
                message: `Failed to create HTML package: ${error.message}`,
                type: 'error'
            });

            throw error;
        }
    }

    /**
     * Handle Package & Publish tab activation
     * This function is called when the Package & Publish tab becomes active
     */
    function onPackagePublishTabActivated() {
        console.log('📦 Package & Publish tab activated');

        // Check if we have template data from Test & Publish
        if (window.pendingTemplateData) {
            console.log('🔧 Found pending template data, initializing...');
            initializePackagePublish(window.pendingTemplateData);
            window.pendingTemplateData = null; // Clear it
            return;
        }

        // Try to get template data from Test Publish
        if (typeof getLastPublicationSelection === 'function') {
            const lastSelection = getLastPublicationSelection();
            if (lastSelection && lastSelection.publicationName && lastSelection.selectedMdFile) {
                console.log('🔧 Found template selection from Test Publish, initializing...');
                const templateData = {
                    name: lastSelection.publicationName,
                    path: lastSelection.selectedMdFile,
                    markdownFile: lastSelection.selectedMdFile,
                    format: lastSelection.formatKey || 'html',
                    lastTest: 'Recently tested'
                };

                initializePackagePublish(templateData);
                return;
            }
        }

        console.log('📦 No template data available for Package & Publish');
    }

    // Initialize page when loaded
    document.addEventListener('DOMContentLoaded', function() {
        console.log('📦 Package & Publish page loaded');

        // Check if we have template data from Test & Publish
        if (window.pendingTemplateData) {
            initializePackagePublish(window.pendingTemplateData);
            window.pendingTemplateData = null; // Clear it
        }
    });

    /**
     * Package & Publish Tab Activation Handler
     * Called when the Package & Publish tab becomes active
     */
    async function onPackagePublishTabActivated() {
        console.log("📦 Package & Publish tab activated");

        // Get template data from the last Test Publish session
        const selectedTemplate = getLastSelectedTemplateFromTestPublish();

        if (selectedTemplate) {
            console.log("📋 Initializing Package & Publish with template data:", selectedTemplate);

            const templateData = {
                name: selectedTemplate.name,
                path: selectedTemplate.markdownFile,
                markdownFile: selectedTemplate.markdownFile,
                format: selectedTemplate.format,
                lastTest: new Date().toISOString()
            };

            // Initialize the Package & Publish interface (will detect formats)
            await initializePackagePublish(templateData);
        } else {
            console.log("📋 No template data available from Test Publish");
            // Initialize with empty state
            initializePackagePublish(null);
        }
    }

    /**
     * Get the last selected template from Test Publish
     * Bridge function to access Test Publish data
     */
    /**
     * Detect which output formats are available for a template
     * by checking which files exist in the template folder
     */
    async function detectAvailableFormats(templateName, baseFilename) {
        console.log('🔍 Detecting available formats for:', templateName, baseFilename);

        const userId = window.HOA_CONFIG?.session?.uid || window.HOA_CONFIG?.session?.authorId || '1';
        const templatePath = `${templateName}/`;

        console.log('📂 Template path for file list:', templatePath);

        try {
            // Get file list from template folder
            const formData = new FormData();
            formData.append('action', 'getFileList');
            formData.append('pathFile', templatePath);

            console.log('📤 Fetching file list...');
            const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                console.error('❌ Failed to get file list - response not ok:', response.status);
                return 'None';
            }

            const result = await response.json();
            console.log('📋 File list response:', result);

            if (result.files && Array.isArray(result.files)) {
                console.log('📁 Files found:', result.files.length);
                result.files.forEach(f => console.log(`  - ${f.name}`));

                const formats = [];

                // Check for each format
                const htmlFile = result.files.find(f => f.name === `${baseFilename}.html`);
                const pdfFile = result.files.find(f => f.name === `${baseFilename}.pdf`);
                const docxFile = result.files.find(f => f.name === `${baseFilename}.docx`);

                console.log('🔍 Format check:', {
                    lookingFor: {
                        html: `${baseFilename}.html`,
                        pdf: `${baseFilename}.pdf`,
                        docx: `${baseFilename}.docx`
                    },
                    found: {
                        html: !!htmlFile,
                        pdf: !!pdfFile,
                        docx: !!docxFile
                    }
                });

                if (htmlFile) formats.push('HTML');
                if (pdfFile) formats.push('PDF');
                if (docxFile) formats.push('Word DOCX');

                const formatsText = formats.length > 0 ? formats.join(', ') : 'None';
                console.log('✅ Detected formats:', formatsText);
                return formatsText;
            }

            console.log('⚠️ No files in result or result not successful');
            return 'None';
        } catch (error) {
            console.error('❌ Error detecting formats:', error);
            return 'None';
        }
    }

    function getLastSelectedTemplateFromTestPublish() {
        console.log('🔍 Debug: Getting last selected template from Test Publish...');

        // Get the current publication selection from Test Publish
        if (typeof getLastPublicationSelection === 'function') {
            const lastSelection = getLastPublicationSelection();
            console.log('🔍 Debug: lastSelection from getLastPublicationSelection():', lastSelection);

            if (lastSelection && lastSelection.publicationName && lastSelection.selectedMdFile) {
                const template = {
                    name: lastSelection.publicationName,
                    markdownFile: lastSelection.selectedMdFile,
                    format: lastSelection.formatKey || 'html'
                };
                console.log('🔍 Debug: Found template from lastSelection:', template);
                return template;
            }
        }

        // Fallback: try to get from stored package info
        if (window.lastSelectedPublication) {
            console.log('🔍 Debug: Found template from window.lastSelectedPublication:', window.lastSelectedPublication);
            return window.lastSelectedPublication;
        }

        console.log('🔍 Debug: No template found - returning null');
        return null;
    }
</script>