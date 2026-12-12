import assert from 'node:assert/strict';
import {
    FALLBACK_MESSAGE,
    FAQ_ENTRIES,
    findAnswer,
    normalizeText,
} from '../../resources/js/components/chatbot/helpChatbotFaq.js';

let assertions = 0;

function check(actual, expected, label) {
    assertions += 1;
    assert.equal(actual, expected, label);
}

function checkMatch(input, expectedId, label) {
    const match = findAnswer(input);
    check(match?.id ?? null, expectedId, `${label} (input: ${JSON.stringify(input)})`);
}

// Every predefined FAQ question must match its own entry.
check(FAQ_ENTRIES.length, 25, 'FAQ contains all 25 questions');

for (const entry of FAQ_ENTRIES) {
    checkMatch(entry.question, entry.id, `exact question for ${entry.id}`);
}

// Common natural-language variations.
const variations = [
    ['How do I create a lead?', 'create-lead'],
    ['add new lead please', 'create-lead'],
    ['HOW DO I CREATE A LEAD?!', 'create-lead'],
    ['how to add a contact', 'add-contact'],
    ['creating a company', 'create-company'],
    ['how do I create a deal', 'create-deal'],
    ['change deal stage', 'manage-deal-stages'],
    ['move a deal to another stage', 'manage-deal-stages'],
    ['how do I create a task', 'create-task'],
    ['complete a task', 'manage-tasks'],
    ['log an activity', 'manage-activities'],
    ['calendar view', 'use-calendar'],
    ['how do I export reports to csv', 'export-reports'],
    ['download report', 'export-reports'],
    ['how to invite a member', 'invite-member'],
    ['invite someone new', 'invite-member'],
    ['switch workspace', 'switch-workspace'],
    ['change organization', 'switch-workspace'],
    ['how do I change my password', 'manage-account'],
    ['update my profile', 'update-profile'],
    ['where are my notifications', 'notifications'],
    ['notification bell', 'notifications'],
    ['what is smartcrm', 'what-is-smartcrm'],
    ['smartcrm', 'what-is-smartcrm'],
    ['roles and permissions', 'roles-permissions'],
    ['organization settings', 'organization-settings'],
    ['global search', 'global-search'],
    ['how do I use global search?', 'global-search'],
    ['manage team members', 'manage-team-members'],
    ['create a team', 'manage-team-members'],
];

for (const [input, expectedId] of variations) {
    checkMatch(input, expectedId, `variation should match ${expectedId}`);
}

// Unknown questions fall back.
checkMatch('what is the weather today', null, 'unrelated question returns null');
checkMatch('tell me a joke', null, 'off-topic question returns null');
checkMatch('', null, 'empty input returns null');
checkMatch('   ', null, 'whitespace input returns null');
check(FALLBACK_MESSAGE.length > 0, true, 'fallback message is defined');

// Normalization behavior.
check(normalizeText('  HeLLo,   WORLD!!  '), 'hello world', 'normalization trims, lowers, strips punctuation');
check(normalizeText('Café — déjà vu'), 'cafe deja vu', 'normalization strips accents');

console.log(`helpChatbot.test.mjs: ${assertions} assertions passed`);
