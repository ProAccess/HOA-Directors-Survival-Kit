(function (root) {
    const registered = new WeakSet();

    function mount(host, definition, options) {
        if (!(host instanceof Element) || !host.isConnected || !host.closest('dialog')?.open) {
            throw new TypeError('Profile preview requires a connected host in an open dialog.');
        }
        if (!root.Vue || !root.BootstrapVue || !root.HOAProfileFormComponents ||
            typeof root.HOAProfilePreviewServices?.create !== 'function' ||
            typeof root.HOAProfileExpressionValues?.fieldValue !== 'function') {
            throw new Error('Profile preview renderer dependencies are unavailable.');
        }
        if (!options || typeof options.onHelpUpdated !== 'function' ||
            typeof options.onValuesChanged !== 'function') {
            throw new TypeError('Profile preview requires help update and value change callbacks.');
        }
        root.Vue.use(root.BootstrapVue);
        if (!registered.has(root.Vue)) {
            const components = root.HOAProfileFormComponents;
            components.registerSection(root.Vue);
            components.registerRow(root.Vue);
            components.registerInput(root.Vue);
            components.registerTooltip(root.Vue);
            registered.add(root.Vue);
        }

        let vm;
        let destroyed = false;
        const services = root.HOAProfilePreviewServices.create(definition, {
            ...options,
            getSections: () => vm?.$refs.theSection,
            onHelpUpdated() {
                if (destroyed) return;
                vm?.$forceUpdate();
                options.onHelpUpdated();
            }
        });
        try {
            vm = new root.Vue({
                data: {
                    ...services.data,
                    authorModeActive: true
                },
                methods: services.methods,
                computed: {
                    profilePreviewHelpSnapshot() {
                        return JSON.stringify(Object.fromEntries(Object.entries(this.fields).map(([name, field]) =>
                            [name, root.HOAProfileExpressionValues.fieldValue(field) ?? ''])));
                    }
                },
                watch: {
                    profilePreviewHelpSnapshot() {
                        services.refreshHelp();
                        options.onValuesChanged();
                    }
                },
                errorCaptured(error) {
                    options.onError(error, 'renderer');
                    return false;
                },
                beforeDestroy() {
                    destroyed = true;
                    services.dispose();
                },
                template: `<div class="hoa-profile-preview-root">
                    <div class="accordion" role="tablist">
                        <input-section v-for="name in sectionNames" :key="name"
                            ref="theSection" :section="formsdata[name]" :section_key="name">
                        </input-section>
                    </div>
                </div>`
            });
            vm.$mount(host);
        } catch (error) {
            destroyed = true;
            if (vm) vm.$destroy();
            services.dispose();
            throw error;
        }
        return Object.freeze({
            root: vm,
            dispose() {
                if (destroyed) return;
                vm.$destroy();
                vm.$el.remove();
            }
        });
    }

    root.HOAProfilePreviewRoot = Object.freeze({mount});
})(window);
