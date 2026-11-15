(function (root) {
    function registerTooltip(Vue) {
        Vue.component('tooltip-item', {
            props: {
                text: String,
            },
            template: `
                            <div class="tooltip-container">
                            <slot></slot>
                            <span class="tooltip-text">{{ text }}</span>
                            </div>
                        `
        });
    }

    root.HOAProfileFormComponents = Object.freeze({registerTooltip});
})(window);
