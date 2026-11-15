const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../js/template-balanced-expressions.js'), 'utf8');
module.exports = context => vm.runInContext(source, context);
