const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const sectionStart = source.indexOf("                Vue.component('input-section',");
const sectionEnd = source.indexOf("                Vue.component('input-items-row',", sectionStart);
assert.ok(sectionStart >= 0 && sectionEnd > sectionStart);
const section = source.slice(sectionStart, sectionEnd);
assert.match(section, /<b-card no-body class="mb-1">/);
assert.match(section, /v-b-toggle="\$root\.profileSectionCollapseId\(section_key\)"/);
assert.match(section, /<b-collapse[^>]*:id="\$root\.profileSectionCollapseId\(section_key\)"/);
assert.doesNotMatch(section, /:id="\\'accordion-\\' \+ section_key"/);

const start = source.indexOf('                        profileSectionCollapseId(sectionKey)');
const end = source.indexOf('                        showProfileSectionVerified(', start);
assert.ok(start >= 0 && end > start);
const context = vm.createContext({});
vm.runInContext('var root = {' + source.slice(start, end) + '};', context);
assert.equal(context.root.profileSectionCollapseId('ar_GovDocs_fields'), 'accordion-ar_GovDocs_fields');
console.log('PASS profile section collapse IDs use the root policy and preserve live targets');
