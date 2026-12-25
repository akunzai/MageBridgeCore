import { test, expect } from '../../../fixtures/joomla';

test.describe('MageBridge Admin - Store switch', () => {
  const cases = [
    { name: 'returns to the page it came from', redirect: 'index.php?option=com_magebridge&view=logs', target: /\/administrator\/index\.php\?option=com_magebridge&view=logs$/ },
    { name: 'does not lead to another site', redirect: 'https://example.com/', target: /\/administrator\/index\.php\?option=com_magebridge$/ },
  ];

  for (const { name, redirect, target } of cases) {
    test(name, async ({ page }) => {
      const query = new URLSearchParams({ option: 'com_magebridge', task: 'switch', redirect });
      const response = await page.request.get(`/administrator/index.php?${query}`, { maxRedirects: 0 });
      const location = new URL(response.headers()['location'], 'https://www.dev.localhost:8443/administrator/');

      expect(location.host).toBe('www.dev.localhost:8443');
      expect(location.href).toMatch(target);
    });
  }
});
