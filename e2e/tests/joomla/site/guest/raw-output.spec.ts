import { test, expect } from '@playwright/test';

/**
 * Output that Magento writes itself must reach the browser as it is, and only on MageBridge pages.
 */
test.describe('Magento output passed through the storefront', () => {
  test('a downloadable sample keeps its type and file name', async ({ request }) => {
    const response = await request.get('/index.php/store?request=downloadable/download/linkSample/link_id/13');

    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('audio/mpeg');
    expect(response.headers()['content-disposition']).toContain('filename=');
  });

  test('search suggestions without a match are empty, not the offline page', async ({ request }) => {
    const response = await request.get('/index.php/store?request=catalogsearch/ajax/suggest&q=zzqqxx');

    expect(response.status()).toBe(200);
    expect((await response.text()).trim()).toBe('');
  });

  test('a Joomla page is not replaced by the answer to a module', async ({ request }) => {
    const response = await request.get('/', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });

    expect(response.status()).toBe(200);
    expect(await response.text()).toContain('content="Joomla!');
  });
});
