import { afterEach, expect, it, vi } from 'vitest';
import { checkHealth } from './health';

afterEach(() => { vi.unstubAllGlobals(); });

it.each([[200, 'ok', true], [503, 'unavailable', false], [200, 'unknown', false]] as const)(
    'checks HTTP %i with status %s', async (code, status, expected) => {
        vi.stubGlobal('fetch', async () => Response.json({ status }, { status: code }));
        expect(await checkHealth(new AbortController().signal)).toBe(expected);
    },
);
