(function (root) {
    function create(definition) {
        const initializer = root.HOAProfileFormInitializer;
        const identifiers = root.HOAProfilePreviewIdentifiers;
        const smartSelect = root.HOAProfileSmartSelect;
        const appearance = root.HOAProfileAppearance;
        const disableRules = root.HOAProfileDisableRules;
        if (typeof initializer?.initializeIsolated !== 'function' ||
            typeof identifiers?.create !== 'function' ||
            typeof smartSelect?.buildIsolated !== 'function' ||
            typeof appearance?.safeCss !== 'function' ||
            typeof appearance?.validateDefinition !== 'function' ||
            typeof disableRules?.evaluateIsolated !== 'function') {
            throw new Error('Profile preview isolation helpers are unavailable.');
        }

        appearance.validateDefinition(definition);
        const state = initializer.initializeIsolated(definition);
        const ids = identifiers.create();
        return {
            data: {
                formsdata: state.formsdata,
                fields: state.fields,
                sectionNames: state.sectionNames
            },
            methods: {
                ...ids,
                getProfileComboPortalContainer(component) {
                    const element = this.$el;
                    const dialog = element?.closest('dialog');
                    if (!dialog || !dialog.open || !element.contains(component?.$el)) {
                        throw new Error('Profile preview dropdown requires its own open dialog.');
                    }
                    return dialog;
                },
                substituteProfileAppearance(component, text) {
                    return appearance.safeCss(component, text);
                },
                evaluateProfileDisableCondition(component, rule) {
                    return disableRules.evaluateIsolated(component, rule);
                },
                buildProfileSmartSelectOptions(field, parentValue) {
                    if (!Object.values(state.fields).includes(field)) {
                        throw new Error('Smart-select field does not belong to this profile preview.');
                    }
                    return smartSelect.buildIsolated(field, parentValue);
                }
            }
        };
    }

    root.HOAProfilePreviewFoundation = Object.freeze({create});
})(window);
