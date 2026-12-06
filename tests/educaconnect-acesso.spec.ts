import { expect, test } from '@playwright/test';

test('configuração da escola exige acesso e webhook rejeita origem sem assinatura', async ({ page, request }) => {
  await page.goto('http://colag.localhost/admin/educaconnect/configuracao');
  await expect(page.locator('input[name="access_token"]')).toHaveCount(0);
  await expect(page).not.toHaveURL(/\/admin\/educaconnect\/configuracao$/);
  const callback = 'http://master.localhost/api/webhooks/educaconnect';
  expect((await request.get(callback)).status()).toBe(403);
  expect((await request.post(callback, { data: { object: 'whatsapp_business_account', entry: [] } })).status()).toBe(403);
});
