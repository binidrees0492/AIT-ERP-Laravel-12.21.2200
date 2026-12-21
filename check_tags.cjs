const fs = require('fs');

const content = fs.readFileSync('resources/js/Components/OrderWorkstationModal.vue', 'utf8');
const lines = content.split('\n');

function checkRange(start, end, label) {
    let stack = [];
    const tagRegex = /<\/?([a-zA-Z0-9_-]+)(\s+[^>]*?)?(\/?)>/g;
    const voidTags = new Set(['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr']);

    for (let lineNum = start; lineNum <= end; lineNum++) {
        const line = lines[lineNum - 1];
        if (!line) continue;

        let match;
        while ((match = tagRegex.exec(line)) !== null) {
            const full = match[0];
            const tagName = match[1].toLowerCase();
            const isSelfClosing = match[3] === '/' || voidTags.has(tagName) || full.endsWith('/>');
            const isClosing = full.startsWith('</');

            if (tagName === 'style' || tagName === 'script') continue;

            if (isClosing) {
                if (stack.length === 0) {
                    console.log(`[${label}] Extra closing tag </${tagName}> at line ${lineNum}`);
                } else {
                    const last = stack.pop();
                    if (last.tagName !== tagName) {
                        console.log(`[${label}] Mismatch at line ${lineNum}: expected </${last.tagName}> (from line ${last.lineNum}), got </${tagName}>`);
                        stack.push(last);
                    }
                }
            } else if (!isSelfClosing) {
                stack.push({ tagName, lineNum });
            }
        }
    }
    if (stack.length > 0) {
        console.log(`[${label}] Unclosed tags:`);
        stack.forEach(t => console.log(`  <${t.tagName}> from line ${t.lineNum}`));
    } else {
        console.log(`[${label}] All tags matched!`);
    }
}

checkRange(2490, 2585, 'Tab 1 Workflow');
checkRange(2586, 2835, 'Tab 2 Assignees');
checkRange(2836, 3118, 'Transition Modal');
checkRange(3119, 3922, 'Tab 3 Cost Validation');
