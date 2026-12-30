// Checks that the minified code is equivalent to the original. Each one returns a comparable value.
import { tokenize } from '@csstools/css-tokenizer';
import { parse as parseJs } from 'acorn';
import { parse as parseHtml } from 'parse5';
import { chromium } from 'playwright';

let browser;

/** Page without access to the network. */
async function newPage(options = {}) {
    browser ??= chromium.launch();
    const context = await (await browser).newContext({ offline: true, ...options });

    return context.newPage();
}

export async function close() {
    await (await browser)?.close();
}

/** Syntax tree, without positions nor how literals are written. */
function js(code, { isModule = false } = {}) {
    const tree = parseJs(code, { ecmaVersion: 'latest', sourceType: isModule ? 'module' : 'script' });

    return JSON.stringify(tree, function (key, value) {
        if (key === 'start' || key === 'end' || (key === 'raw' && this.type === 'Literal')) {
            return undefined;
        }

        return typeof value === 'bigint' ? `${value}n` : value;
    });
}

/**
 * Chromium keeps the text of the values with "var()" and similar functions, so their numbers and optional spaces are compared here. Spaces
 * around "+" and "-" are important.
 */
function normalizeVariables(declarations) {
    const parts = [[]];
    let depth = 0;

    for (const token of tokenize({ css: declarations })) {
        const [type, text] = token;
        depth += type === 'function-token' || ['(', '[', '{'].includes(text) ? 1 : [')', ']', '}'].includes(text) ? -1 : 0;

        if (type === 'semicolon-token' && depth === 0) {
            parts.push([]);
        } else {
            parts.at(-1).push(token);
        }
    }

    return parts.map((tokens) => {
        const code = tokens.map(([, text]) => text).join('').trim();

        if (code.startsWith('--') || !tokens.some(([type, text]) => type === 'function-token' && ['attr(', 'env(', 'var('].includes(text.toLowerCase()))) {
            return code;
        }

        const ignoresSpaceAfter = (token) => !token || token[0] === 'function-token' || [',', '*', '/', '(', ':'].includes(token[1]);
        const ignoresSpaceBefore = (token) => !token || [',', '*', '/', ')'].includes(token[1]);

        return tokens
            .filter((token, i) => token[0] !== 'whitespace-token' || !(ignoresSpaceAfter(tokens[i - 1]) || ignoresSpaceBefore(tokens[i + 1])))
            .map(([type, text, , , data]) => {
                if (type === 'whitespace-token') {
                    return ' ';
                }

                return ['number-token', 'dimension-token', 'percentage-token'].includes(type)
                    ? `${data.signCharacter ?? ''}${Math.abs(data.value)}${data.unit ?? ''}${type === 'percentage-token' ? '%' : ''}`
                    : text;
            })
            .join('');
    });
}

/** Chromium also keeps the text of the conditions that it does not know, where the space after ":" is optional. */
function normalizeCondition(header) {
    if (!/^@(media|supports)\b/.test(header)) {
        return header;
    }

    const tokens = tokenize({ css: header });

    return tokens.filter(([type], i) => type !== 'whitespace-token' || tokens[i - 1]?.[0] !== 'colon-token').map(([, text]) => text).join('');
}

/** Rules as Chromium understands them. */
async function css(code) {
    const page = await newPage();
    const rules = await page.evaluate((text) => {
        const sheet = new CSSStyleSheet();
        sheet.replaceSync(text);

        const read = (rule) => {
            const start = rule.cssText.indexOf('{');

            if (start === -1) {
                return [rule.cssText, '', []];
            }

            const children = [...(rule.cssRules ?? [])];
            const declarations = children.length ? (rule.style?.cssText ?? '') : rule.cssText.slice(start + 1, rule.cssText.lastIndexOf('}'));

            return [rule.cssText.slice(0, start), declarations, children.map(read)];
        };

        return [...sheet.cssRules].map(read);
    }, code);
    await page.context().close();

    if (rules.length === 0) {
        throw new Error('Chromium did not find any rule');
    }

    const normalize = ([header, declarations, children]) => [normalizeCondition(header), normalizeVariables(declarations), children.map(normalize)];

    return JSON.stringify(rules.map(normalize));
}

/** Attributes, with the inline styles as Chromium understands them. */
async function attributes(list = []) {
    return Promise.all(list.map(async ({ name, value }) => [name, name === 'style' ? await css(`a{${value}}`) : value]));
}

const HIDDEN_SPACES = ['html', 'head', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'colgroup'];

/** Tree of the document, without comments and with consecutive spaces as one. */
async function htmlTree(node, isPreserved = false) {
    const children = [];

    for (const child of node.childNodes ?? []) {
        if (child.nodeName === '#comment') {
            continue;
        }

        if (child.nodeName !== '#text') {
            children.push(await htmlTree(child, isPreserved || ['pre', 'textarea'].includes(child.nodeName)));
        } else if (node.nodeName === 'script') {
            const type = node.attrs.find(({ name }) => name === 'type')?.value ?? '';

            if (['', 'module', 'text/javascript'].includes(type)) {
                children.push(js(child.value, { isModule: type === 'module' }));
            } else {
                children.push(type.includes('json') ? json(child.value) : child.value);
            }
        } else if (node.nodeName === 'style') {
            children.push(await css(child.value));
        } else if (isPreserved) {
            children.push(child.value);
        } else if (child.value.trim() !== '' || !HIDDEN_SPACES.includes(node.nodeName)) {
            const text = child.value.replace(/[ \t\r\n\f]+/g, ' ');
            const last = children.length - 1;

            // The text around a comment is only one
            if (typeof children[last] === 'string') {
                children[last] = (children[last] + text).replace(/ +/g, ' ');
            } else {
                children.push(text);
            }
        }
    }

    return [node.nodeName, await attributes(node.attrs), children];
}

async function screenshot(html) {
    const images = [];

    for (const width of [400, 1280]) {
        const page = await newPage({ viewport: { width, height: 800 } });
        await page.setContent(html);
        // Their controls are not always drawn in the same way. They still use their space
        await page.addStyleTag({ content: 'audio, iframe, progress, video { visibility: hidden !important }' });
        images.push((await page.screenshot({ fullPage: true, animations: 'disabled' })).toString('base64'));
        await page.context().close();
    }

    return images.join('\n');
}

async function html(code) {
    return JSON.stringify(await htmlTree(parseHtml(code))) + (await screenshot(code));
}

async function svg(code) {
    const source = `data:image/svg+xml;base64,${Buffer.from(code).toString('base64')}`;
    const page = await newPage();
    await page.setContent(`<img src="${source}">`);
    const width = await page.evaluate(async () => {
        const image = document.images[0];
        await image.decode();

        return image.naturalWidth;
    });
    await page.context().close();

    if (width === 0) {
        throw new Error('The image is empty');
    }

    return screenshot(`<body style="margin:0"><img style="width:100%" src="${source}">`);
}

/** Document as Chromium reads it, without comments nor spaces between elements. */
async function xml(code) {
    const page = await newPage();
    const result = await page.evaluate((text) => {
        const tree = new DOMParser().parseFromString(text, 'application/xml');

        if (tree.querySelector('parsererror')) {
            throw new Error(tree.querySelector('parsererror').textContent);
        }

        const comments = tree.evaluate('//comment()', tree, null, XPathResult.ORDERED_NODE_SNAPSHOT_TYPE);

        for (let i = 0; i < comments.snapshotLength; i++) {
            comments.snapshotItem(i).remove();
        }

        tree.normalize();
        const texts = tree.evaluate('//text()[not(normalize-space()) and ../*]', tree, null, XPathResult.ORDERED_NODE_SNAPSHOT_TYPE);

        for (let i = 0; i < texts.snapshotLength; i++) {
            texts.snapshotItem(i).remove();
        }

        return new XMLSerializer().serializeToString(tree.documentElement);
    }, code);
    await page.context().close();

    return result;
}

function json(code) {
    return JSON.stringify(JSON.parse(code));
}

export const checks = { js, css, html, svg, xml, json };
