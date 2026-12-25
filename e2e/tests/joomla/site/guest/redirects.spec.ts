import { test, expect, type Page } from '@playwright/test';

/**
 * A redirect of Magento must reach the browser, so that the next page is again a Joomla page.
 */
const store = (request: string) => `/store?request=${request}`;

async function expectStorefront(page: Page, request: string) {
  await expect(page).toHaveURL((url) => (url.searchParams.get('request') ?? '').replace(/\/$/, '') === request);
  await expect(page.locator('#magebridge-content')).toBeVisible();
}

test.describe('Magento redirects on the storefront', () => {
  test('a guest who opens the account gets the login page', async ({ page }) => {
    await page.goto(store('customer/account'));
    await expectStorefront(page, 'customer/account/login');
  });

  test('an empty checkout leads to the cart', async ({ page }) => {
    await page.goto(store('checkout/onepage'));
    await expectStorefront(page, 'checkout/cart');
  });

  test('a redirect to the Magento homepage leads to the store page', async ({ page }) => {
    await page.goto(store('newsletter/subscriber/new'));
    await expectStorefront(page, '');
  });

  test('the visitor gets the status of Magento', async ({ request }) => {
    const response = await request.get(store('customer/account'), { maxRedirects: 0 });

    expect(response.status()).toBe(302);
  });

  test('an AJAX call is redirected as well', async ({ page }) => {
    await page.goto(store('customer/account/login'));
    const response = await page.request.get(store('customer/account'), {
      maxRedirects: 0,
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
    });

    expect(response.status()).toBe(302);
    expect(response.headers()['location']).toContain('request=customer/account/login');
  });

  test('the message that comes with a redirect is shown', async ({ page }) => {
    await page.goto(store('newsletter/subscriber/confirm/id/999999/code/unknown'));

    await expectStorefront(page, '');
    await expect(page.locator('#system-message-container')).toContainText('Invalid subscription ID.');
  });

  test('an intermediate page does not lead to another site', async ({ request }) => {
    const redirectTo = async (target: string) => {
      const url = store(`magebridge/redirect/index/url/${Buffer.from(target).toString('base64')}`);
      const response = await request.get(url, { maxRedirects: 0 });

      return new URL(response.headers()['location'], 'https://www.dev.localhost:8443');
    };

    expect((await redirectTo('https://example.com/')).host).toBe('www.dev.localhost:8443');
    expect((await redirectTo('https://www.dev.localhost:8443/store?request=contacts')).searchParams.get('request')).toBe('contacts');
    expect((await redirectTo('checkout/cart')).searchParams.get('request')).toBe('checkout/cart');
  });
});
