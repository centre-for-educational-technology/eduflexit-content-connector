import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isRetryable, isTrustedOrigin, normalizeHost, parseContext, retryDelay } from '../../resources/js/xapi-bridge.js';

test('trusts an exact host and its subdomains over https', () => {
    assert.equal(isTrustedOrigin('https://vara.h5p.ee', ['h5p.ee']), true);
    assert.equal(isTrustedOrigin('https://h5p.ee', ['h5p.ee']), true);
    assert.equal(isTrustedOrigin('https://VARA.H5P.EE', ['h5p.ee']), true);
});

test('accepts full origins as trusted entries', () => {
    assert.equal(normalizeHost('https://Vara.H5P.ee'), 'vara.h5p.ee');
    assert.equal(normalizeHost('vara.h5p.ee/'), 'vara.h5p.ee');
    assert.equal(isTrustedOrigin('https://vara.h5p.ee', ['https://vara.h5p.ee']), true);
});

test('normalizes ports and Unicode names the way browsers report origins', () => {
    assert.equal(normalizeHost('vara.h5p.ee:8443'), 'vara.h5p.ee');
    assert.equal(isTrustedOrigin('https://vara.h5p.ee:8443', ['vara.h5p.ee:8443']), true);
    assert.equal(isTrustedOrigin('https://xn--ppevara-00a.ee', ['õppevara.ee']), true);
    assert.equal(normalizeHost('   '), '');
});

test('rejects look-alike hosts, plain http and malformed origins', () => {
    assert.equal(isTrustedOrigin('https://evilh5p.ee', ['h5p.ee']), false);
    assert.equal(isTrustedOrigin('https://h5p.ee.evil.com', ['h5p.ee']), false);
    assert.equal(isTrustedOrigin('http://vara.h5p.ee', ['h5p.ee']), false);
    assert.equal(isTrustedOrigin('null', ['h5p.ee']), false);
    assert.equal(isTrustedOrigin('https://vara.h5p.ee', []), false);
    assert.equal(isTrustedOrigin('https://vara.h5p.ee', ['']), false);
});

test('parses only plain objects as context', () => {
    assert.deepEqual(parseContext('{"resource_id":12,"session_id":3}'), { resource_id: 12, session_id: 3 });
    assert.deepEqual(parseContext('[1,2]'), {});
    assert.deepEqual(parseContext('42'), {});
    assert.deepEqual(parseContext('not json'), {});
    assert.deepEqual(parseContext(undefined), {});
});

test('retries network errors, rate limiting and server errors only', () => {
    assert.equal(isRetryable(0), true);
    assert.equal(isRetryable(429), true);
    assert.equal(isRetryable(503), true);
    assert.equal(isRetryable(501), false);
    assert.equal(isRetryable(419), false);
    assert.equal(isRetryable(422), false);
    assert.equal(isRetryable(401), false);
});

test('backs off exponentially unless Retry-After is given', () => {
    assert.equal(retryDelay(1, 1000), 1000);
    assert.equal(retryDelay(3, 1000), 4000);
    assert.equal(retryDelay(3, 1000, '2'), 2000);
    assert.equal(retryDelay(2, 1000, 'Wed, 21 Oct 2026 07:28:00 GMT'), 2000);
});

test('caps retry delays', () => {
    assert.equal(retryDelay(1, 1000, '120', 30000), 30000);
    assert.equal(retryDelay(10, 1000, null, 30000), 30000);
});
