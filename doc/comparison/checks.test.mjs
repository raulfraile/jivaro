// The checks have to accept equivalent code, and reject any change in the behaviour.
import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { checks, close } from './checks.mjs';

const CASES = [
    ['js', 'a = 1.0; // b', 'a=1;', 'a=2;'],
    ['js', 'return_ = a\n(b)', 'return_=a(b)', 'return_=a;(b)'],
    ['css', 'a { color: #ffffff }', 'a{color:#fff}', 'a{color:#ffe}'],
    ['css', 'a :hover { top: 0 }', 'a :hover{top:0}', 'a:hover{top:0}'],
    ['css', 'a { top: calc(var(--b) * 0.5) }', 'a{top:calc(var(--b)*.5)}', 'a{top:calc(var(--b)*5)}'],
    ['css', 'a { top: calc(var(--b) + 1px) }', 'a{top:calc(var(--b) + 1px)}', 'a{top:calc(var(--b) +1px)}'],
    ['css', '@media print { a { top: var(--b, 1px) } }', '@media print{a{top:var(--b,1px)}}', '@media screen{a{top:var(--b,1px)}}'],
    ['css', '@media (-ms-a: b) { a { top: 0 } }', '@media (-ms-a:b){a{top:0}}', '@media (-ms-a:c){a{top:0}}'],
    ['css', '@supports selector(a :hover) { a { top: 0 } }', '@supports selector(a :hover){a{top:0}}', '@supports selector(a:hover){a{top:0}}'],
    ['css', 'a { top: attr(b type(<number>)) }', 'a{top:attr(b type(<number>))}', 'a{top:attr(c type(<number>))}'],
    ['css', 'a { --b: 1  2 }', 'a{--b: 1  2}', 'a{--b:1 3}'],
    ['html', '<p>a  <!-- b --> <b>c</b></p>', '<p>a <b>c</b></p>', '<p>a<b>c</b></p>'],
    ['html', '<pre>a  b</pre>', '<pre>a  b</pre>', '<pre>a b</pre>'],
    ['html', '<p style="top: 0px">a</p>', '<p style="top:0px">a</p>', '<p style="top:1px">a</p>'],
    ['html', '<script type="module">import "a"; b()</script>', '<script type="module">import"a";b()</script>', '<script type="module">import"a";c()</script>'],
    ['html', '<script type="text/template">a  b</script>', '<script type="text/template">a  b</script>', '<script type="text/template">a b</script>'],
    ['xml', '<a> <b>c </b> </a>', '<a><b>c </b></a>', '<a><b>c</b></a>'],
    ['json', '{ "a": 1 }', '{"a":1}', '{"a":2}'],
    ...[['5', '6']].map(([same, other]) => {
        const svg = (radius) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="20" height="20"><circle cx="10" cy="10" r="${radius}"/></svg>`;

        return ['svg', svg(`${same}.0`), svg(same), svg(other)];
    }),
];

for (const [type, original, equivalent, different] of CASES) {
    test(`${type}: ${original}`, async () => {
        const expected = await checks[type](original);

        assert.equal(await checks[type](equivalent), expected);
        assert.notEqual(await checks[type](different), expected);
    });
}

after(close);
