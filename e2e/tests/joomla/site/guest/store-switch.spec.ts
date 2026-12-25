import { test, expect } from '@playwright/test';

test.describe('Store switch on the storefront', () => {
  // The fields of the form in mod_magebridge_switcher
  const cases = [
    { name: 'returns to the page it came from', redirect: 'https://www.dev.localhost:8443/store?view=root', target: 'https://www.dev.localhost:8443/store?view=root' },
    { name: 'does not lead to another site', redirect: 'https://example.com/', target: 'https://www.dev.localhost:8443/' },
  ];

  for (const { name, redirect, target } of cases) {
    test(name, async ({ request }) => {
      const response = await request.post('/index.php', {
        form: { option: 'com_magebridge', task: 'switch', magebridge_store: 'v:default', redirect },
        maxRedirects: 0,
      });

      expect(response.headers()['location']).toBe(target);
    });
  }
});
