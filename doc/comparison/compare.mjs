// Generates ../comparison.md. See the section "How to repeat it" of that file.
import { spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import cssnano from 'cssnano';
import { minify as htmlMinifier } from 'html-minifier-terser';
import postcss from 'postcss';
import { optimize } from 'svgo';
import { minify as terser } from 'terser';
import { checks, close } from './checks.mjs';

const directory = import.meta.dirname;
const root = `${directory}/../..`;
const php = (process.env.PHP ?? 'php').split(' ');

const read = (path) => readFileSync(`${directory}/${path}`, 'utf8');
const versionOf = (name) => JSON.parse(read(`node_modules/${name}/package.json`)).version;

const SECTIONS = {
    js: ['JavaScript', 'terser'],
    css: ['CSS', 'cssnano'],
    html: ['HTML', 'html-minifier-terser'],
    svg: ['SVG', 'svgo'],
    xml: ['XML', null],
    json: ['JSON', null],
};

const OTHERS = {
    js: async (code, { isModule }) => (await terser(code, { module: isModule })).code,
    css: async (code) => (await postcss([cssnano()]).process(code, { from: undefined })).css,
    html: (code) => htmlMinifier(code, { collapseWhitespace: true, conservativeCollapse: true, removeComments: true, minifyCSS: true, minifyJS: true }),
    svg: (code) => optimize(code).data,
};

async function load(file) {
    if (file.package) {
        return { code: read(`node_modules/${file.package}/${file.file}`), version: versionOf(file.package) };
    }

    const response = await fetch(file.url);

    if (!response.ok) {
        throw new Error(`${file.url}: ${response.status}`);
    }

    const code = await response.text();

    if (createHash('sha256').update(code).digest('hex') !== file.sha256) {
        throw new Error(`${file.url} has changed`);
    }

    return { code, version: file.version };
}

const OPTIONS = { xml: ['--remove-spaces'] };

function jivaro(code, type) {
    return new Promise((resolve, reject) => {
        const child = spawn(php[0], [...php.slice(1), 'bin/jivaro', `--type=${type}`, ...(OPTIONS[type] ?? [])], {
            cwd: root,
            stdio: ['pipe', 'pipe', 'inherit'],
        });
        const chunks = [];
        child.stdout.on('data', (chunk) => chunks.push(chunk));
        child.on('error', reject);
        child.on('close', (status) => (status === 0 ? resolve(Buffer.concat(chunks).toString()) : reject(new Error(`Jivaro: ${status}`))));
        child.stdin.end(code);
    });
}

const size = (code) => Buffer.byteLength(code);
const gzip = (code) => gzipSync(code, { level: 9 }).length;
const kilobytes = (bytes) => `${(bytes / 1000).toFixed(1)} KB`;
const saving = (before, after) => `${(100 * (1 - after / before)).toFixed(0)}%`;

async function compare(file) {
    const { code, version } = await load(file);
    const minified = await jivaro(code, file.type);
    const other = await OTHERS[file.type]?.(code, file);
    const [before, after] = await Promise.all([code, minified].map((text) => checks[file.type](text, file)));

    console.log(`${before === after ? 'OK  ' : 'FAIL'} ${file.name} ${version}: ${size(code)} -> ${size(minified)}`);

    return {
        type: file.type,
        isEqual: before === after,
        cells: [
            `${file.name} ${version}`,
            kilobytes(size(code)),
            kilobytes(size(minified)),
            saving(size(code), size(minified)),
            kilobytes(gzip(code)),
            kilobytes(gzip(minified)),
            ...(other === undefined ? [] : [`${kilobytes(size(other))} (${kilobytes(gzip(other))})`]),
        ],
    };
}

const files = JSON.parse(read('files.json'));
const results = [];

// Several at the same time, without using too much memory
await Promise.all(Array.from({ length: 4 }, async () => {
    for (let index = results.length; index < files.length; index = results.length) {
        results.push(null);
        results[index] = await compare(files[index]);
    }
}));

await close();

const failures = results.filter(({ isEqual }) => !isEqual);

if (failures.length > 0) {
    console.error(`${failures.length} files are not equivalent, so the page was not updated`);
    process.exit(1);
}

const tables = Object.entries(SECTIONS).map(([type, [title, tool]]) => {
    const rows = results.filter((result) => result.type === type).map(({ cells }) => cells);
    const header = ['File', 'Original', 'Jivaro', 'Saving', 'Original, gzip', 'Jivaro, gzip', ...(tool ? [`${tool} ${versionOf(tool)} (gzip)`] : [])];

    return [`### ${title}`, '', ...[header, header.map((_, i) => (i ? '---:' : '---')), ...rows].map((row) => `| ${row.join(' | ')} |`)].join('\n');
});

writeFileSync(`${directory}/../comparison.md`, read('template.md').replace('{{ tables }}', () => tables.join('\n\n')));
