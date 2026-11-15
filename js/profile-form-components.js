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

    root.HOAProfileFormComponents = Object.freeze({registerSection, registerRow, registerTooltip});
})(window);
