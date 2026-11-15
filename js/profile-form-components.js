(function (root) {
    function registerSection(Vue) {
        Vue.component('input-section', { // =========== Component to contain a row of fields. Will be one or more in each section.
            data() {
                return {
                    secErrMsgToDisplay: "",
                    newState: "",
                    lastSecState: "",
                    fi: 0,
                }
            },
            props: {
                section: Object,
                section_key: String,
                row: Array,
                sectionRefs: Array,
            },
            computed: {
                section_hue: function() {
                    return this.section._section_hue ?? 0; // Return section hue
                },
                section_background_img: function() { // Darker for text
                    return this.section._section_background_img ?? ""; // Get section background
                },
                section_color: function() { // Darker for text
                    return 'hsl(' + this.section_hue + ', 90%, 35%)';
                },
            },
            methods: {
                async validateSec(silent) {
                    this.$root.$emit('bv::hide::tooltip'); // Doesn't seem to work
                    const state = await this.$root.getProfileComponentValidation();
                    if (state.status !== 'ready' || !this.$root.isProfileComponentValidationCurrent(state)) return null;
                    const count = this.applySectionValidation(state.results, silent);
                    this.$root.recheckProfileAfterSectionValidation();
                    return count;
                },

                applySectionValidation(results, silent) {
                    let counter = 0 // Initialize counter;
                    for (const row of this.$refs.theRow ?? []) {
                        const inputs = row.$refs.theInput ?? [];
                        this.fi = 0; // Reset field index
                        while (this.fi < inputs.length) { // For each row reference
                            let result = inputs[this.fi].applyValidationResult(results[inputs[this.fi].fldname]);
                            if (result[1].length > 0) { // If error message exists
                                counter += 1; // Increment error counter
                            }
                            ++this.fi; // Increment field index
                        }
                    }
                    this.section._section_errors = counter; // Store number of errors in section object
                    if (silent) return counter; // If silent validation, return error count without updating display

                    const errs = this.section._section_errors; // Get number of errors in section
                    if (errs > 0) {
                        this.secErrMsgToDisplay = errs + (errs > 1 ? " issues " : " issue ");
                    } else {
                        this.secErrMsgToDisplay = "";
                    }
                    this.section.section_errMsg = this.secErrMsgToDisplay; // Store error message in section object

                    this.newState = (errs === 0 ? "ok" : "error");
                    //if (this.newState == "ok" && this.lastSecState == "error") {
                    let iconError = "";
                    if (this.newState == "ok" && this.lastSecState !== "ok") {
                        iconError = "errorToOk";
                        //} else if (this.newState === "error" && this.lastSecState === "ok") {
                    } else if (this.newState === "error" && this.lastSecState !== "error") {
                        iconError = "okToError";
                    } else {
                        iconError = "";
                    }
                    this.lastSecState = this.newState; // Store recent state of section
                    const okToError = (iconError === "okToError" ? true : false);
                    const errorToOk = (iconError === "errorToOk" ? true : false);
                    let useAnim = (iconError === "errorToOk" || iconError === "okToError" ? true : false);
                    let err_element = this.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("sec_err_icon_", this.section_key)));
                    let ok_element = this.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("sec_ok_icon_", this.section_key)));
                    if (useAnim && okToError) {
                        err_element.classList.add("sec_err_icon_status"); // Show error icon
                        ok_element.classList.remove("sec_ok_icon_status");
                    } else if (useAnim && errorToOk || this.newState === "ok") {
                        err_element.classList.remove("sec_err_icon_status"); // Remove error icon
                        ok_element.classList.add("sec_ok_icon_status");
                    }
                    err_element = this.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("sec_err_msg_", this.section_key)));
                    if (useAnim && okToError) {
                        err_element.classList.add("sec_errMsg_status"); // Show error message
                    } else if (useAnim && errorToOk || this.newState === "ok") {
                        err_element.classList.remove("sec_errMsg_status"); // Remove error message
                    }
                    if (this.newState === "ok") { // If all entries in section are valid
                        this.$root.showProfileSectionVerified(this.section);
                    }
                    return counter; // Return number of errors
                },

                removeSecStatus() {
                    let ok_element = this.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("sec_ok_icon_", this.section_key)));
                    let err_element = this.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("sec_err_icon_", this.section_key)));
                    ok_element.classList.remove("sec_ok_icon_status"); // Remove any error or ok icon
                    err_element.classList.remove("sec_err_icon_status");
                    err_element = this.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("sec_err_msg_", this.section_key)));
                    err_element.classList.remove("sec_errMsg_status"); // Remove any error message
                },

                getObjName(obj) { // Return object name from object
                    return Object.values(obj).join("");
                },
            },
            template: `<b-card no-body class="mb-1">
                 <b-card-header header-tag="header" :style="{color: section_color}"
                 class="p-1" role="button" v-b-toggle="$root.profileSectionCollapseId(section_key)">
                 <h3 :style="{color: section_color, \'margin-left\': \'8px\'}">
                 {{section.section_descrip}}

                 <div style = "float: right">
                 <div v-if="section_key !== \'setup\'" :style="{float:\'right\', position: \'relative\', \'z-index\': \'2\', top: \'-4px\'}"><button class="btn_small" :style="{color: section_color}" @click.prevent.stop="validateSec(false)" v-b-tooltip="{delay: {show: 1000, hide: 100}}" title="Click to verify this section information has been correctly entered. Once ALL sections have been checked and verified, you may begin creating documents.">CHECK ENTRIES</button></div>

                 <span v-if="section_key.substr(0, 3) === \'ar_\'">
                 <div :id="$root.profileMarkerId(\'sec_err_icon_\', section_key)" class="sec_err_icon" style="float:right"><img src="/images/symbol_caution.svg" :style="{width: \'100%\'}"></div>

                 <div :id="$root.profileMarkerId(\'sec_ok_icon_\', section_key)" class="sec_ok_icon" style="float:right"><img src="/images/symbol_checkmark.svg" :style="{width: \'100%\'}"></div>

                 <div :id="$root.profileMarkerId(\'sec_err_msg_\', section_key)" class="sec_errMsg">{{this.secErrMsgToDisplay}}</div>
                 </span>
                 </div>

                 </h3></b-card-header>
                 <b-collapse class="collapsed" :id="$root.profileSectionCollapseId(section_key)" :accordion="this.section_key" role="tabpanel" >
                 <b-card-body :style="{\'padding-top\': \'0px\'}"><b-card-text>

                 <input-items-row ref="theRow" @triggerValidateSec="validateSec(false)" @triggerremoveSecStatus="removeSecStatus"
                 v-for="(row, row_index) in this.section._rows" :key="row.name"
                 :section="section" :section_key="section_key" :section_color="section_color" :section_background_img="section_background_img"
                 :row="row" >
                 </input-items-row>
                 </b-card-text></b-card-body></b-collapse></span></b-card>`
        })

    }

    function registerRow(Vue) {
        Vue.component('input-items-row', { // =========== Define component for row of inputs
            data() {
                return {
                    //name: "inputFieldBox",
                    refX: this.$children[0],
                    fld: {},
                    fldname: "",
                    labelWidth: "",
                    labelAlign: "",
                }
            },
            props: {
                section: Object,
                section_key: String,
                //section_hue: Number,
                section_color: String,
                //section_background: String,
                row: Array,
            },
            computed: { // Get values for row appearance
                section_hue: function() {
                    return this.section._section_hue ?? 1; // Return section hue
                },
                section_background_img: function() {
                    return this.substituteVars(this.section._section_background_img) ?? ""; // Return section background
                },
                section_border: function() {
                    let str = this.section?.section_appearance?.section_border || this.$root.formsdata.setup?.setup?.default_appearance?.default_section_border || ""; // Get border}
                    return this.substituteVars(str);
                },
                section_border_top: function() {
                    let str = this.section?.section_appearance?.section_border_top || this.$root.formsdata.setup?.setup?.default_appearance?.default_section_border_top || ""; // Get top border}
                    return this.substituteVars(str);
                },
                section_border_right: function() {
                    let str = this.section?.section_appearance?.section_border_right || this.$root.formsdata.setup?.setup?.default_appearance?.default_section_border_right || ""; // Get right border}
                    return this.substituteVars(str);
                },
                section_border_bottom: function() {
                    let str = this.section?.section_appearance?.section_border_bottom || this.$root.formsdata.setup?.setup?.default_appearance?.default_section_border_bottom || ""; // Get bottom border}
                    return this.substituteVars(str);
                },
                section_border_left: function() {
                    let str = this.section?.section_appearance?.section_border_left || this.$root.formsdata.setup?.setup?.default_appearance?.default_section_border_left || ""; // Get left border}
                    return this.substituteVars(str);
                },
            },

            methods: {
                substituteVars(str) { // Substitute variables in string
                    return this.$root.substituteProfileAppearance(this, str);
                },

                shouldRenderField(item) {
                    const fld = item?.fld || {};
                    if (this.$root && this.$root.authorModeActive) {
                        const uploadTarget = String(fld.upload_target || '').replace(/^\//, '');
                        if (fld.type === 'file' && uploadTarget === 'governing_docs/') {
                            return false;
                        }
                    }
                    return true;
                },
                hasVisibleFields(row) {
                    if (!Array.isArray(row)) {
                        return false;
                    }
                    return row.some(item => this.shouldRenderField(item));
                },

                /*                         removeErrMsg(elem) {
                                            elem.innerHTML = "";
                                            return "";
                                        },
                 */
                getIconError(iconErrorArray) {
                    let fldname = iconErrorArray[0]; // Get field name
                    let iconError = iconErrorArray[1]; // Get icon error status
                    this.section[fldname].errMsg = iconErrorArray[2]; // Get error message
                    let okToError = (iconError === "okToError" ? true : false);
                    let errorToOk = (iconError === "errorToOk" ? true : false);
                    let useAnim = (iconError === "errorToOk" || iconError === "okToError" ? true : false);
                    //err_status = ((useAnim && okToError) ? "fld_err_icon_status" : "");
                    let element = this.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("icon_", fldname)));
                    if (useAnim && okToError) {
                        element.classList.add("fld_err_icon_status");
                    } else if (useAnim && errorToOk) {
                        element.classList.remove("fld_err_icon_status");
                    }
                    element = this.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("errMsgID_", fldname)));
                    if (iconErrorArray[2].length > 0) {
                        element.textContent = iconErrorArray[2];
                        element.classList.add("errMsg_status");
                    } else {
                        element.classList.remove("errMsg_status");
                        element.textContent = "";
                    }
                    return iconError;
                },

            },
            template: // Layout of row with fields
                        `<div v-if="hasVisibleFields(row)" class="container-fluid" :style="{\'background-image\': section_background_img, \'border-top\': section_border_top, \'border-right\': section_border_right, \'border-bottom\': section_border_bottom, \'border-left\': section_border_left, padding: \'5px 25px 8px 25px\'}">

                        <div class="row" :style="{padding: \'0px 8px\'}">
                        <div v-for="(item, i) in row" v-if="shouldRenderField(item)" :key=\'item.name\' :style="{padding: \'5px 10px\'}">

                        <div :style="{clear: \'both\', float: \'left\'}">

                        <div class="prompt-col" v-if="item.fld.label !== undefined" :style="{width: item.fld.label_width, \'text-align\': item.fld.label_align}"><label :for="[\'text\', \'number\', \'tel\', \'email\', \'url\', \'textarea\', \'select_smart\'].includes(item.fld.type) ? $root.profileControlId(item.fldname) : null">{{item.fld.label}} </label></div>

                        <div class="input-col" :style="{\'display\': \'inline-block\'}">

                        <div class="input_field relative" :style="{\'z-index\': \'1\'}"><input-item ref="theInput" @iconAnim="getIconError" @triggerValidateSec="$emit(\'triggerValidateSec\')" @triggerremoveSecStatus="$emit(\'triggerremoveSecStatus\')" :section=\'section\' :fldname=\'item.fldname\' :fld=\'item.fld\' :type=\'item.fld.type\' :section_color=\'section_color\' :fldLabel=\'item.fld.placeholder\'></input-item></div><div v-if="item.fld.errCheck && !item.fld.optional && item.fld.type != \'checkbox\' && item.fld.type != \'checkbox_h\' && item.fld.type != \'radio\'" class="required_astrsk">*</div>

                        <div :id="$root.profileMarkerId(\'icon_\', item.fldname)" v-if="item.fld.errCheck" class="fld_err_icon"><img src="/images/symbol_caution.svg" :style="{width: \'100%\', \'z-index\': \'0\', \'padding-bottom\': \'5px\'}"></div>
                        </div>

                        <div :id="$root.profileMarkerId(\'errMsgID_\', item.fldname)" v-if="item.fld.errCheck" class="errMsg"></div>

                        </div></div></div></div>`
        })

    }

    function registerInput(Vue) {
        Vue.component('input-item', { // =========== Define a new component for input field
            data() {
                return {
                    inputValue: "",
                    comboOpen: false, // combobox panel visibility
                    comboFilter: '', // text the user is typing in the combobox
                    comboDirty: false, // true once user types while panel is open
                    // comboTop/Left/Width removed — panel is a body-level DOM portal
                };
            },
            props: {
                section: Object,
                row: Array,
                fld: Object,
                fldname: String,
                section_color: String,
                fldLabel: String,
                lastFldState: String,
                newState: String,
                emsg: String,
                errMsg: String,
                function_params: String,
                /*                        inputType: {
                                           type: String,
                                           default: 'text'
                                       },
                */
            },
            emits: {
                iconError: String,
            },

            methods: {
                // 'width' in formfields.json is a size class ("cf_size_small") or, for a field the scale does not
                // fit, a CSS length ("100px"); a length becomes the field's width, anything else its class.
                fieldWidthIsLength: function() {
                    return /^\d+(\.\d+)?(px|em|rem|ch|%)$/.test(String(this.fld.width ?? '').trim());
                },
                fieldWidthClass: function() {
                    return this.fieldWidthIsLength() ? '' : this.fld.width;
                },
                fieldWidthStyle: function() {
                    return this.fieldWidthIsLength() ? {
                        width: String(this.fld.width).trim()
                    } : {};
                },
                getHelp: function() {
                    if (this.fld.hlpMsg == undefined) { // Ensure help message exists
                        this.fld.hlpMsg = "";
                    }
                    return this.$root.readProfileFieldHelp(this.fld.hlpMsg);
                },

                screenAndReformatInput(event) {
                    let value = event.target.value;
                    switch (this.fld.type) {
                        case 'number':
                            //value = value.replace(/[^0-9]/g, ''); // Allow only digits
                            value = value.replace(/[^0-9.,]/g, ''); // Allow only digits
                            break;
                        case 'tel':
                            value = value.replace(/[^0-9\-+() ]/g, ''); // Allow digits, dashes, plus, parentheses, and spaces
                            break;
                        case 'email':
                            value = value.replace(/[^a-zA-Z0-9@._-]/g, ''); // Allow alphanumeric characters and email-specific symbols
                            break;
                        case 'url':
                            value = value.replace(/[^a-zA-Z0-9:/.?&=_-]/g, ''); // Allow URL-specific characters
                            break;
                        default:
                            // For text and other input types, no specific screening
                            break;
                    }
                    //this.inputValue = value;
                    this.fld.value = value;
                },

                reformatInput() {
                    switch (this.fld.type) {
                        case 'tel':
                            // Example: Reformat phone number to (123) 456-7890
                            this.fld.value = this.fld.value.replace(
                                /^(\d{3})(\d{3})(\d{4})$/,
                                '($1) $2-$3'
                            );
                            break;
                        case 'email':
                            // Example: Convert email to lowercase
                            this.fld.value = this.fld.value.toLowerCase();
                            break;
                        case 'url':
                            // Example: Ensure URL starts with http:// or https://
                            if (
                                this.fld.value &&
                                !/^https?:\/\//i.test(this.fld.value)
                            ) {
                                this.fld.value = 'http://' + this.fld.value;
                            }
                            break;
                        default:
                            // For text and other input types, no specific reformatting
                            break;
                    }
                    this.$root.handleProfileFieldEdit(this.fldname);
                    this.validate(false); // Validate field and display any error status and message
                },

                async validate(silent) {
                    if ((this.fld.type === "checkbox" || this.fld.type === "checkbox_h") && Object.keys(this.fld.options).length === 1) {
                        this.fld.value = Object.values(this.fld.options)[0];
                    }
                    this.applyDisableRules();
                    const state = await this.$root.getProfileComponentValidation();
                    if (state.status !== 'ready' || !this.$root.isProfileComponentValidationCurrent(state)) return null;
                    const result = this.applyValidationResult(state.results[this.fldname]);
                    this.$root.recheckProfileAfterFieldValidation();
                    return result;
                },

                applyValidationResult: function(result) {
                    // Note:  'errMsg' is previous error message.  'emsg' is new error message.
                    let emsg = result.message;
                    let newState = "ok"; // Initialize new state
                    let lastFldState = ""; // Initialize last field state

                    this.iconError = ""; // Initialize icon error
                    if (this.fld.errMsg == undefined) { // Ensure error message exists
                        this.fld.errMsg = "";
                    }
                    if (this.fld.errMsg.length > 0) { // Determine previous state
                        lastFldState = "error";
                    } else {
                        lastFldState = "ok";
                    }

                    this.fld.errCheck = this.fld.errCheck ?? ""; // See if error check exists
                    if (this.fld.errCheck !== "") { // If error check exists
                        newState = (emsg === "" ? "ok" : "error");
                        if (newState == "ok" && lastFldState == "error") {
                            this.iconError = "errorToOk";
                            this.section._section_errors -= 1; // Decrement section error count
                        } else if (newState == "error" && lastFldState == "ok") {
                            this.iconError = "okToError";
                            this.section._section_errors += 1; // Increment section error count
                        } else {
                            this.iconError = "";
                        }
                        this.$emit('iconAnim', [this.fldname, this.iconError, emsg]); // Emit icon animation back to parent
                        if (lastFldState !== newState) { // If state has changed, trigger revision of section error status
                            this.$emit('triggerremoveSecStatus'); // Trigger display of section status
                        }
                    }
                    return [this.iconError, emsg]; // Return error message
                },

                // Apply this field's `disable` rule(s) (single {condition, targets} object
                // or an array of them) against its CURRENT value. Callable independently of
                // validate() so initial page render / profile load can sync disabled state
                // without re-running error checks on untouched fields.
                applyDisableRules: function() {
                    if (!this.fld.disable) return;
                    const disableRules = Array.isArray(this.fld.disable) ? this.fld.disable : [this.fld.disable];
                    for (const rule of disableRules) {
                        if (this.$root.evaluateProfileDisableCondition(this, rule, disableRules)) { // If condition exists to disable specified inputs
                            for (let f of rule.targets) {
                                let iname = this.$root.profileControlName(f);
                                let element = this.$root.$el.querySelector('[name="' + CSS.escape(iname) + '"]');
                                if (element) {
                                    element.setAttribute("disabled", "disabled");
                                }
                            }
                            Logger.debug("Disabled: " + rule.targets.join(", "));
                        } else {
                            for (let f of rule.targets) {
                                let iname = this.$root.profileControlName(f);
                                let element = this.$root.$el.querySelector('[name="' + CSS.escape(iname) + '"]');
                                if (element) {
                                    element.removeAttribute("disabled");
                                }
                            }
                            Logger.debug("Enabled: " + rule.targets.join(", "));
                        }
                    }
                },

                process_smart_select: async function() { // Process smart select field entry
                    const val_selected = this.fld.value; // Get selected value
                    const formFields = this.$root.fields;
                    let validation_result;
                    let selectionValid = true;
                    let _columns;
                    let i = 0;
                    try { // Get columns of alternative values if select_smart dropdown
                        let opts = this.fld.opts; // Get selected value
                        _columns = this.fld.options._columns ?? [0]; // Get columns of alternative values
                        let first_column = this.fld.options._columns[0] ?? 0; // Get first, key column
                        let _select_column = this.fld.options._select_column ?? 0; // Get column to display in smart select menu
                        let _record_column = this.fld.options._record_column ?? 0; // Get column to record
                        if (val_selected !== "") { // If value selected
                            //while (val_selected !== _columns[i][_select_column] && i < _columns.length) { // Locate option that includes selected value
                            while (val_selected !== _columns[i][_select_column] && i < _columns.length) { // Locate option that includes selected value
                                i++; // Increment counter
                            }
                            if (val_selected === _columns[i][_select_column]) { // Set value to user-selected option
                                this.fld.value = _columns[i][_record_column]; // Set value to column for recording
                                selectionValid = true;
                            } else {
                                selectionValid = false;
                                console.warn("The selected value " + val_selected + " was not found in the list of options (options_list) for the field " + this.fldname + ". (Did you forget to include it?)");
                            }
                        }
                    } catch (e) {
                        selectionValid = false;
                        //console.warn("The 'select_smart' dropdown input for the '" + this.fldname + "' field is not correctly configured for use with 'autofill' or 'column-select' feature). Check to ensure 'option_labels' and 'auto_fills' are correct. — " + e);
                    }
                    validation_result = await this.validate(false); // Validate this field
                    if (!validation_result) return null;
                    if (validation_result[1].length > 0) { // If error message exists
                        return validation_result; // Return and reject validation result
                    }
                    if (selectionValid) { // If option label selected is valid
                        let key = _columns[i][0]; // Get key for selected value
                        // When this field has `depends_on`, options are grouped by parent
                        // value: options[parentValue][key].auto_fills. Otherwise flat:
                        // options[key].auto_fills.
                        let optionEntry;
                        if (this.fld.depends_on) {
                            const parentFld = formFields[this.fld.depends_on];
                            const parentValue = (parentFld && parentFld.value) ?
                                parentFld.value :
                                (parentFld && parentFld.default_value) ? parentFld.default_value : '';
                            const parentKey = parentValue.toString().toLowerCase();
                            const group = this.fld.options[parentKey];
                            optionEntry = (group && typeof group === 'object') ? group[key] : undefined;
                        } else {
                            optionEntry = this.fld.options[key];
                        }
                        let autofills = (optionEntry && optionEntry.auto_fills) ? optionEntry.auto_fills : []; // Get autofills array
                        if (autofills.length > 0) { // If autofills
                            try {
                                for (const autofill of autofills) { // For each autofill in field
                                    let sel_num = autofill.source_column ?? -1; // Get source column
                                    let source;
                                    try {
                                        //source = (this.fld.options._columns[i][sel_num] ?? opts[0]) ?? ""; // Get autofill source
                                        source = (this.fld.options._columns[i][sel_num]); // Get autofill source
                                    } catch (e) {
                                        source = this.fld.options._columns[i][0]; // Autofill from first option
                                    }
                                    let dest = autofill.dest_field ?? ""; // Get destination field
                                    let overwrite = autofill.overwrite; // Get overwrte flag

                                    if (formFields[dest] !== undefined && sel_num !== -1) { // If destination field exists and source found
                                        if (formFields[dest].value === "" || overwrite) { // If destination field empty or overwrite flag set
                                            try {
                                                formFields[dest].value = source; // Overwrite destination with source
                                            } catch (e) {
                                                console.warn("Cannot autofill field " + dest + " with value " + source + "."); // Warn if cannot autofill
                                            }
                                        }
                                    }
                                    const icon = this.$root.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("icon_", dest)));
                                    const message = this.$root.$el.querySelector("#" + CSS.escape(this.$root.profileMarkerId("errMsgID_", dest)));
                                    if (icon) icon.classList.remove("fld_err_icon_status");
                                    if (message) {
                                        message.classList.remove("errMsg_status");
                                        message.textContent = "";
                                    }
                                }
                            } catch (e) {
                                console.warn("Cannot process autofills for field " + this.fldname + ": ", e);
                            }
                        }
                    }
                    // If any other field declares `depends_on === this.fldname`, refresh
                    // its option list now (parent value just changed) and clear it if its
                    // current value isn't valid in the new option set.
                    try {
                        for (const otherKey in formFields) {
                            const other = formFields[otherKey];
                            if (!other || other.depends_on !== this.fldname || other.type !== 'select_smart') continue;
                            this.$root.buildProfileSmartSelectOptions(other, this.fld.value);
                            if (other.value) {
                                const recCol = (other.options && other.options._record_column) ?? 0;
                                const cols = (other.options && other.options._columns) ?? [];
                                const stillValid = cols.some(c => c[recCol] === other.value);
                                if (!stillValid) other.value = '';
                            }
                        }
                    } catch (e) {
                        this.$root.reportProfileSmartSelectRefreshError(this, e);
                    }
                    console.log("Smart select field " + this.fldname + " processed.");
                    return validation_result; // Return validation result
                },

                // ── Custom combobox helpers for select_smart ─────────────────────────
                // The dropdown is rendered as a raw DOM div appended directly to
                // document.body, so it is completely outside the form's stacking
                // context — the same effective scheme as the native <datalist> it
                // replaces. No z-index changes are needed inside the form at all.

                comboFilteredOpts: function() {
                    if (!this.comboDirty) {
                        return this.fld.opts || [];
                    }
                    const q = (this.comboFilter || '').toLowerCase();
                    const opts = this.fld.opts || [];
                    if (!q) return opts;
                    return opts.filter(o => String(o).toLowerCase().includes(q));
                },

                onComboFocus: function() {
                    clearTimeout(this._comboBlurTimer);
                    this._comboBlurTimer = null;
                    this.comboFilter = this.fld.value || '';
                    this.comboDirty = false;
                    this.comboOpen = true;
                    this._comboCreatePortal();
                },

                onComboInput: function(event) {
                    this.comboFilter = event.target.value;
                    this.comboDirty = true;
                    this.fld.value = event.target.value; // Allow free-text values
                    this.comboOpen = true;
                    this._comboRefreshPortal();
                },

                onComboKeydown: function(event) {
                    if (event.key === 'Escape') {
                        this.comboOpen = false;
                        this.comboFilter = '';
                        this.comboDirty = false;
                        this._comboDestroyPortal();
                        return;
                    }
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        this.comboOpen = false;
                        this._comboDestroyPortal();
                        this.process_smart_select();
                        this.comboFilter = '';
                        this.comboDirty = false;
                    }
                },

                onComboBlur: function() {
                    clearTimeout(this._comboBlurTimer);
                    this._comboBlurTimer = setTimeout(() => {
                        this._comboBlurTimer = null;
                        // Commit typed text (including custom values not in options).
                        if (this.comboDirty) {
                            this.fld.value = this.comboFilter;
                        }
                        this.comboOpen = false;
                        this.comboDirty = false;
                        this.process_smart_select();
                        this.comboFilter = '';
                        this._comboDestroyPortal();
                    }, 180);
                },

                selectComboOption: function(opt) {
                    this.fld.value = opt;
                    this.comboOpen = false;
                    this.comboFilter = '';
                    this._comboDestroyPortal();
                    this.process_smart_select();
                },

                _comboCreatePortal: function() {
                    this._comboDestroyPortal();
                    const input = this.$refs.comboInput;
                    if (!input) return;
                    const rect = input.getBoundingClientRect();
                    const panel = document.createElement('div');
                    panel.setAttribute('data-combo-portal', this.fldname);
                    Object.assign(panel.style, {
                        position: 'fixed',
                        top: rect.bottom + 'px',
                        left: rect.left + 'px',
                        width: rect.width + 'px',
                        background: '#fff',
                        border: '1px solid #bbb',
                        borderRadius: '4px',
                        maxHeight: '220px',
                        overflowY: 'auto',
                        zIndex: '99999',
                        boxShadow: '0 3px 8px rgba(0,0,0,.15)',
                        fontFamily: 'inherit',
                        fontSize: '1rem'
                    });
                    document.body.appendChild(panel);
                    this._comboPortal = panel;
                    this._comboRefreshPortal();
                },

                _comboRefreshPortal: function() {
                    const panel = this._comboPortal;
                    if (!panel) return;
                    const opts = this.comboFilteredOpts();
                    const current = this.fld.value;
                    const self = this;
                    panel.innerHTML = '';
                    if (opts.length === 0) {
                        const empty = document.createElement('div');
                        empty.textContent = 'No matching options';
                        empty.style.cssText = 'padding:8px 10px;color:#999;font-size:0.9em;';
                        panel.appendChild(empty);
                        return;
                    }
                    opts.forEach(function(opt) {
                        const div = document.createElement('div');
                        div.textContent = opt;
                        div.style.cssText = 'padding:8px 10px;cursor:pointer;font-size:0.97em;';
                        div.style.background = (opt === current) ? '#e8f2ff' : 'transparent';
                        div.addEventListener('mouseover', function() {
                            div.style.background = '#f0f0f0';
                        });
                        div.addEventListener('mouseout', function() {
                            div.style.background = (opt === current) ? '#e8f2ff' : 'transparent';
                        });
                        div.addEventListener('mousedown', function(e) {
                            e.preventDefault();
                            self.selectComboOption(opt);
                        });
                        panel.appendChild(div);
                    });
                },

                _comboDestroyPortal: function() {
                    if (this._comboPortal) {
                        this._comboPortal.remove();
                        this._comboPortal = null;
                    }
                },

                /*                         clean_input: function(data) { // Safeguard input
                                            if (data === undefined) {
                                                data = "";
                                            }
                                            if (typeof data === "string") {
                                                data = data.trim();
                                            }
                                            return data;
                                        },
                 */
                checkThisEmail: function() { // Check for valid e-mail address
                    let field = this.fld;
                    let atpos = field.value.indexOf("@", 0);
                    let dotpos = field.value.lastIndexOf(".");
                    if (atpos < 1 || dotpos < atpos + 2 || dotpos + 2 >= field.value.length) {
                        emsg = "Please enter a correct e-mail address.";
                    } else {
                        emsg = "";
                    }
                    return emsg; // Return error message
                },

                btn_function: function() { // Process button function
                    this.$root.executeProfileButtonAction(this);
                    console.log("Button function called");
                    return true; // Return result
                },

                openFilePicker() {
                    if (this.$refs.fileInput) {
                        this.$refs.fileInput.click();
                    }
                },

                onFileDragOver() {
                    this.$set(this.fld, 'isDragOver', true);
                },

                onFileDragLeave() {
                    this.$set(this.fld, 'isDragOver', false);
                },

                async onFileDrop(event) {
                    this.$set(this.fld, 'isDragOver', false);
                    const dropped = event.dataTransfer?.files?.[0];
                    if (dropped) {
                        await this.$root.uploadProfileDocument(this, dropped);
                    }
                },

                async onFileSelected(event) {
                    const selected = event.target?.files?.[0];
                    if (selected) {
                        await this.$root.uploadProfileDocument(this, selected);
                    }
                },

                async uploadSelectedFile(file) {
                    const accept = (this.fld.accept || '').toLowerCase();
                    if (accept.length > 0) {
                        const allowed = accept.split(',').map(x => x.trim()).filter(Boolean);
                        const lowerName = file.name.toLowerCase();
                        const matchesAllowed = allowed.some(ext => lowerName.endsWith(ext));
                        if (!matchesAllowed) {
                            this.$set(this.fld, 'uploadStatus', 'Unsupported format. Use PDF, DOCX, RTF, or TXT.');
                            return;
                        }
                    }

                    const assn_ID = (typeof getAssnID === 'function') ? getAssnID() : '';
                    if (!assn_ID) {
                        this.$set(this.fld, 'uploadStatus', 'Cannot upload: association ID unavailable. Save profile first.');
                        return;
                    }

                    const formData = new FormData();
                    formData.append('action', 'uploadFile');
                    formData.append('assn_ID', assn_ID);
                    formData.append('pathFile', this.fld.upload_target || 'governing_docs/');
                    formData.append('fileToUpload', file);

                    const fileUtilsUrl = window.HOA_CONFIG?.url_path_file_utils || '../docs_factory/utilities/file_functions.php';
                    this.$set(this.fld, 'uploading', true);
                    this.$set(this.fld, 'uploadStatus', 'Uploading...');

                    try {
                        const response = await hoaFetch(fileUtilsUrl, {
                            method: 'POST',
                            body: formData
                        });

                        const result = await response.json();
                        const target = (this.fld.upload_target || 'governing_docs/').replace(/^\//, '');
                        this.fld.value = target + file.name;
                        if (!response.ok) {
                            const duplicateExists = response.status === 409 || String(result.error || '').toLowerCase().includes('already exists');
                            if (!duplicateExists) {
                                throw new Error(result.error || ('Upload failed (' + response.status + ')'));
                            }
                        }

                        this.$set(this.fld, 'uploadStatus', response.ok ? 'Processing...' : 'File exists already. Processing existing file...');

                        const processResult = await this.processGoverningDocumentByPath(this.fld.value, fileUtilsUrl, assn_ID);
                        if (Array.isArray(processResult.suggestions) && processResult.suggestions.length > 0 && this.$root && typeof this.$root.addGoverningSuggestions === 'function') {
                            this.$root.addGoverningSuggestions(processResult.suggestions);
                        }
                        if (this.$root && typeof this.$root.persistProfileIfReady === 'function') {
                            this.$root.persistProfileIfReady();
                        }
                        if (this.$root && typeof this.$root.fetchGoverningDocsRetentionStatus === 'function') {
                            this.$root.fetchGoverningDocsRetentionStatus();
                        }

                        this.$set(this.fld, 'uploading', false);
                        this.$set(this.fld, 'uploadStatus', 'Analyzed (' + (processResult.characters || 0) + ' chars). Review the form below.');
                    } catch (error) {
                        this.$set(this.fld, 'uploading', false);
                        this.$set(this.fld, 'uploadStatus', error.message || 'Upload failed.');
                    }
                },

                async processGoverningDocumentByPath(relativePath, fileUtilsUrl, assn_ID) {
                    const processForm = new FormData();
                    processForm.append('action', 'processGoverningDocument');
                    processForm.append('assn_ID', assn_ID);
                    processForm.append('pathFile', relativePath);
                    // Pass AIEnhance checkbox state so backend can gate the health check.
                    const aiEnhance = (typeof window.isCreateAiEnhanceEnabled === 'function') ?
                        window.isCreateAiEnhanceEnabled() :
                        false;
                    processForm.append('ai_enhance_enabled', aiEnhance ? '1' : '0');

                    const processResponse = await hoaFetch(fileUtilsUrl, {
                        method: 'POST',
                        body: processForm
                    });

                    const processResult = await processResponse.json();
                    if (!processResponse.ok || processResult.error) {
                        throw new Error(processResult.error || ('Processing failed (' + processResponse.status + ')'));
                    }
                    return processResult;
                },

                shouldShowProcessingSpinner(statusText, isUploading) {
                    if (isUploading === true) return true;
                    const text = String(statusText || '').toLowerCase();
                    return text.includes('processing') || text.includes('uploading');
                },
            },

            mounted: function() {
                // Component mounted - no additional setup needed for select_smart fields.
                // (Governing documents are no longer re-analyzed automatically on
                // load; AI runs only when a document is uploaded, and results are
                // persisted via the profile save.)

                // Sync any fields this one controls to its CURRENT (default or loaded)
                // value, since disable state otherwise only updates on user interaction.
                this.$nextTick(() => this.applyDisableRules());
            },

            beforeDestroy: function() {
                clearTimeout(this._comboBlurTimer);
                this._comboBlurTimer = null;
                this._comboDestroyPortal(); // clean up any open body-level panel
            },

                    template: `<div v-if="fld.type === \'heading\'" :class="fld.style" style="padding-top:16px">{{fld.text}}</div>

                        <!-- Single-line text input -->
                        <div class="relative" :class="fieldWidthClass()" :style="fieldWidthStyle()" v-else-if="fld.type === \'text\' || fld.type === \'number\' || fld.type === \'tel\' || fld.type === \'email\' || fld.type === \'url\'" style="padding-top:12px">
                            <tooltip-item :text="getHelp()">
                                <input :id="$root.profileControlId(fldname)" :name="$root.profileControlName(fldname)" :type="fld.type" v-model="fld.value" @input="screenAndReformatInput" placeholder=" " class="input-base" :class="{ \'has-value\': fld.value && fld.value.trim() !== \'\' }" @change="reformatInput" style="z-index: 1"><label :for="$root.profileControlId(fldname)" class="floating-label">{{fld.placeholder}}</label>
                            </tooltip-item>
                        </div>

                        <!-- Multi-line text input -->
                        <div class="relative" :class="fieldWidthClass()" :style="fieldWidthStyle()" v-else-if="fld.type === \'textarea\'" style="padding-top:12px;">
                            <tooltip-item :text="getHelp()">
                                <textarea :id="$root.profileControlId(fldname)" :name="$root.profileControlName(fldname)" v-model="fld.value" placeholder="" class="input-base" @change=this.validate(false) style="z-index: 1; resize: both"></textarea>
                            </tooltip-item>
                        </div>

                        <!-- Custom combobox replacing html-5 datalist.
                             Dropdown is a raw DOM div appended to document.body (_comboCreatePortal),
                             so it shares the same effective z-index scheme as the native datalist:
                             nothing special is needed inside the form itself. -->
                        <div class="relative" :class="fieldWidthClass()" :style="fieldWidthStyle()" v-else-if="fld.type === \'select_smart\'" style="padding-top:12px">
                            <tooltip-item :text="getHelp()">
                                <input
                                    ref="comboInput"
                                    :id="$root.profileControlId(fldname)"
                                    :name="$root.profileControlName(fldname)"
                                    :value="comboOpen ? comboFilter : fld.value"
                                    placeholder=" "
                                    class="input-base"
                                    :class="{ \'has-value\': fld.value && fld.value.trim() !== \'\' }"
                                    @focus="onComboFocus"
                                    @input="onComboInput"
                                    @keydown="onComboKeydown"
                                    @blur="onComboBlur"
                                    autocomplete="off"
                                    style="z-index:1"
                                /><label :for="$root.profileControlId(fldname)" class="floating-label">{{fldLabel}}</label>
                            </tooltip-item>
                        </div>

                        <!-- Checkbox -->
                        <div v-else-if="fld.type === 'file'" :class="fieldWidthClass()" :style="fieldWidthStyle()" style="padding-top:12px">
                            <tooltip-item :text="getHelp()">
                                <div
                                    class="governing-upload-dropzone"
                                    :style="{
                                        border: fld.isDragOver ? '2px solid #2f6db3' : '1.5px dashed #9aa8b6',
                                        borderRadius: '8px',
                                        padding: '10px 12px',
                                        background: fld.isDragOver ? '#eef5ff' : '#fbfcfe',
                                        cursor: 'pointer'
                                    }"
                                    @click="openFilePicker"
                                    @dragover.prevent="onFileDragOver"
                                    @dragleave.prevent="onFileDragLeave"
                                    @drop.prevent="onFileDrop"
                                >
                                    <input
                                        ref="fileInput"
                                        type="file"
                                        :accept="fld.accept || '.pdf,.docx,.rtf,.txt'"
                                        style="display:none"
                                        @change="onFileSelected"
                                    />
                                    <div style="font-weight:600; color:#2f3b4a;">{{ fld.placeholder || 'Upload file' }}</div>
                                    <div style="font-size:0.86em; color:#66798a; margin-top:2px;">Drag/drop or click to browse (PDF, DOCX, RTF, TXT)</div>
                                    <div v-if="fld.value" style="font-size:0.85em; color:#2f6db3; margin-top:6px;">Current file: {{ fld.value }}</div>
                                    <div v-if="fld.uploadStatus" style="font-size:0.84em; margin-top:6px; color:#4d5f70; display:flex; align-items:center; gap:6px; min-height:1.6rem;">
                                        <span>{{ fld.uploadStatus }}</span>
                                        <span
                                            v-if="shouldShowProcessingSpinner(fld.uploadStatus, fld.uploading)"
                                            class="governing-status-spinner"
                                            role="status"
                                            aria-label="Processing"
                                        ></span>
                                    </div>
                                </div>
                            </tooltip-item>
                        </div>

                        <!-- Checkbox -->
                        <div v-else-if="fld.type === \'checkbox\'" style="position: relative; top: 14px"><span v-for="(opt,i) in fld.options" :key="i">
                            <tooltip-item :text="getHelp()">
                                <label><input type="checkbox" :name="$root.profileControlName(fldname)" v-model="fld.options[i]" @change=validate(false) style="margin-right:4px" :value="opt"><span v-if="Object.keys(fld.options).length === 1">{{fld.placeholder}}</span><span v-else>{{i}}</span></label>
                                &ensp;&ensp;
                            </tooltip-item>
                        </span></div>

                        <!-- Checkbox Horizontal -->
                        <div v-else-if="fld.type === \'checkbox_h\'" style="position: relative; top: 8px; display: flex; flex-wrap: wrap; gap: 16px; align-items: center;">
                            <span v-for="(opt,i) in fld.options" :key="i" style="display: inline-flex; align-items: center; white-space: nowrap; padding-bottom:8px;">
                                <tooltip-item :text="getHelp()">
                                    <label style="margin: 0;"><input type="checkbox" :name="$root.profileControlName(fldname)" v-model="fld.options[i]" @change=validate(false) style="margin-right:4px" :value="opt"><span v-if="Object.keys(fld.options).length === 1">{{fld.placeholder}}</span><span v-else>{{i}}</span></label>
                                </tooltip-item>
                            </span>
                        </div>

                        <!-- Radio button -->
                        <div v-else-if="fld.type === \'radio\'" style="position: relative; top: 14px"><span v-for="(opt,i) in fld.options" :key="i">
                            <tooltip-item :text="getHelp()">
                                <label><input type="radio" v-model="fld.value" :name="$root.profileControlName(fldname)" style="margin-right:4px" :value="i" @change=validate(false)>{{i}}</label>&ensp;&ensp;
                            </tooltip-item>
                        </span></div>

                        <!-- Button -->
                        <div v-else-if="fld.type === \'button\'"><button class="dialog-button" :style="{color: section_color}" v-on:click.prevent="btn_function">{{fldLabel}}</button></div>`
        })

    }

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

    root.HOAProfileFormComponents = Object.freeze({registerSection, registerRow, registerInput, registerTooltip});
})(window);
