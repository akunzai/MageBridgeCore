import { test, expect } from '@playwright/test';
import { JoomlaSiteUrls } from '../../../helpers';

test('the product page loads script files from Magento', async ({ page }) => {
  await page.goto(JoomlaSiteUrls.magebridge.simpleProduct);

  await expect(page.locator('script[src*="//store.dev.localhost"]').first()).toBeAttached();
});

test('Magento inline head scripts are defined on the storefront', async ({ page }) => {
  await page.goto(JoomlaSiteUrls.magebridge.simpleProduct);

  const settings = await page.evaluate(() => {
    const magento = window as unknown as {
      optionalZipCountries?: string[];
      Mage?: { Cookies?: { domain?: string | null } };
    };

    return { countries: magento.optionalZipCountries, domain: magento.Mage?.Cookies?.domain };
  });

  expect(Array.isArray(settings.countries)).toBe(true);
  expect(settings.domain).toBeNull();
});
