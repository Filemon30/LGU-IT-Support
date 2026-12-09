const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = readFileSync(path.join(__dirname, '../../public/assets/js/staff.js'), 'utf8');

function wrapWithFunctions() {
    const wrapped = `
        (function() {
            ${script}
            return { fillStaffEmailFromLastName };
        })();
    `;
    const context = vm.createContext({ document: { addEventListener() {} } });
    return vm.runInContext(wrapped, context);
}

function setup(lastName = 'Dela Cruz', currentEmail = '') {
    const last = { value: lastName };
    const email = { value: currentEmail };
    const context = vm.createContext({
        document: {
            addEventListener() {},
            querySelector(selector) {
                if (selector === '#info-staff-modal [name="last"]') return last;
                if (selector === '#account-staff-modal [name="email"]') return email;
                return null;
            },
        },
    });
    const wrapped = `
        (function() {
            ${script}
            return { fillStaffEmailFromLastName };
        })();
    `;
    const { fillStaffEmailFromLastName } = vm.runInContext(wrapped, context);
    return { fillStaffEmailFromLastName, last, email };
}

test('the account email is generated from the normalized last name', () => {
    for (const [lastName, expected] of [
        ['SANTOS', 'santos@biringancity.gov.ph'],
        [' Dela Cruz ', 'delacruz@biringancity.gov.ph'],
        ['De la Peña', 'delapena@biringancity.gov.ph'],
        ["O'Connor", 'oconnor@biringancity.gov.ph'],
    ]) {
        const { fillStaffEmailFromLastName, email } = setup(lastName);
        fillStaffEmailFromLastName();
        assert.equal(email.value, expected);
    }
});

test('a previously generated email updates when the last name is corrected', () => {
    const { fillStaffEmailFromLastName, last, email } = setup('Santos');
    fillStaffEmailFromLastName();
    last.value = 'Reyes';
    fillStaffEmailFromLastName();
    assert.equal(email.value, 'reyes@biringancity.gov.ph');
});

test('a manually adjusted email is not overwritten on returning to the account step', () => {
    const { fillStaffEmailFromLastName, last, email } = setup('Santos');
    fillStaffEmailFromLastName();
    email.value = 'santos2@biringancity.gov.ph';
    last.value = 'Reyes';
    fillStaffEmailFromLastName();
    assert.equal(email.value, 'santos2@biringancity.gov.ph');
});

test('blank last names do not generate a bare domain', () => {
    const { fillStaffEmailFromLastName, email } = setup('   ');
    fillStaffEmailFromLastName();
    assert.equal(email.value, '');
});
