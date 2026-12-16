(function (root) {
    function create(data, options) {
        if (!data || !data.fields || typeof data.fields !== 'object') {
            throw new TypeError('Profile preview actions require isolated fields.');
        }
        if (typeof options?.notify !== 'function') {
            throw new TypeError('Profile preview actions require a visible notification callback.');
        }
        const fields = data.fields;

        function requireField(component, type) {
            const name = component?.fldname;
            if (typeof name !== 'string' || !Object.prototype.hasOwnProperty.call(fields, name) ||
                fields[name] !== component.fld || component.fld.type !== type) {
                throw new Error('Action field does not belong to this profile preview.');
            }
        }

        return Object.freeze({
            executeProfileButtonAction(component) {
                requireField(component, 'button');
                options.notify('Button actions are unavailable in profile preview. No action was performed.');
            },
            async uploadProfileDocument(component) {
                requireField(component, 'file');
                if (typeof component.$set !== 'function') {
                    throw new TypeError('Profile preview upload status cannot be displayed.');
                }
                component.$set(component.fld, 'uploading', false);
                component.$set(component.fld, 'uploadStatus', 'Uploads are unavailable in profile preview. No file was uploaded.');
                if (component.$refs?.fileInput) component.$refs.fileInput.value = '';
            }
        });
    }

    root.HOAProfilePreviewActions = Object.freeze({create});
})(window);
