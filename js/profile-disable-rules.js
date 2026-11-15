(function (root) {
    function evaluateIsolated(component, rule) {
        const condition = rule?.condition;
        const value = component.fld.value;
        switch (condition) {
            case '{String(this.fld.value).toLowerCase().includes("homeowners")}':
                return String(value).toLowerCase().includes('homeowners');
            case '{!String(this.fld.value).toLowerCase().includes("homeowners")}':
                return !String(value).toLowerCase().includes('homeowners');
            case '{!!this.fld.value.includes("self")}':
                if (typeof value !== 'string' && !Array.isArray(value)) {
                    throw new TypeError('Profile disable condition requires a string or array value.');
                }
                return value.includes('self');
            default:
                throw new Error('Unsupported profile disable condition: ' + String(condition));
        }
    }

    root.HOAProfileDisableRules = Object.freeze({evaluateIsolated});
})(window);
