import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

test('search results escape indexed HTML while preserving match highlights', async () => {
    const cases = [
        ['<img src=x onerror="alert(1)">', '&lt;img src=x onerror="alert(1)"&gt;'],
        ['<em>Laravel</em> & friends', '<em>Laravel</em> &amp; friends'],
        ['<em onclick="alert(1)">Laravel</em>', '&lt;em onclick="alert(1)"&gt;Laravel</em>'],
        ['<svg onload="alert(1)"></svg>', '&lt;svg onload="alert(1)"&gt;&lt;/svg&gt;'],
        ['&lt;img&gt;', '&amp;lt;img&amp;gt;'],
        ['1 < 2 > 0 & "quotes"', '1 &lt; 2 &gt; 0 &amp; "quotes"'],
        ['こんにちは café', 'こんにちは café'],
    ];
    let response;
    const client = { search: async () => response };
    const context = vm.createContext({ window: {} });
    const source = await readFile(new URL('../../resources/js/search.js', import.meta.url), 'utf8');
    const module = new vm.SourceTextModule(source, {
        context,
        initializeImportMeta(meta) { meta.env = {}; },
    });
    await module.link(specifier => {
        assert.equal(specifier, 'algoliasearch/lite');

        return new vm.SyntheticModule(['liteClient'], function () {
            this.setExport('liteClient', () => client);
        }, { context });
    });
    await module.evaluate();

    const view = await readFile(new URL('../../resources/views/_partials/_search.blade.php', import.meta.url), 'utf8');
    const expressions = [...view.matchAll(/x-html="([^"]+)"/g)].map(match => match[1]);
    assert.equal(expressions.length, 6);

    const config = context.window.searchConfig();
    config.searchQuery = 'Laravel';

    for (const [value, expected] of cases) {
        response = { results: [
            { nbHits: 1, hits: [{ _highlightResult: { subject: { value } }, _snippetResult: { body: { value } } }] },
            { nbHits: 1, hits: [{ _highlightResult: { title: { value } }, _snippetResult: { body: { value } } }] },
            { nbHits: 1, hits: [{ _highlightResult: { username: { value }, name: { value } } }] },
        ] };
        await config.search();
        Object.assign(context, config, {
            thread: config.threads.threads[0],
            article: config.articles.articles[0],
            user: config.users.users[0],
        });

        for (const expression of expressions) {
            assert.equal(vm.runInContext(expression, context), expected, `${expression}: ${value}`);
        }
    }
});
