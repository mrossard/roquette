import { test, expect } from '../../fixtures/base';

test.describe('Administration — Espaces de travail', () => {
  test('la confirmation de suppression reste ouverte et bloque la suppression tant que non confirmée', async ({ page }) => {
    const wsName = `E2E Workspace ${Date.now()}`;

    // 1. Créer un espace privé via le formulaire standard
    await page.goto('/channels/general');
    const csrfToken = await page.evaluate(
      () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
    );
    const createRes = await page.request.post('/workspaces/create', {
      form: {
        _csrf_token: csrfToken,
        name: wsName,
        description: 'Workspace temporaire E2E',
      },
    });
    expect(createRes.ok()).toBeTruthy();

    // 2. Aller dans l'admin des espaces (qui utilise hx-boost="true")
    await page.goto('/admin/workspaces');
    const row = page.locator('table.admin-table tbody tr', { hasText: wsName });
    await expect(row).toBeVisible();

    // 3. Cliquer sur Supprimer : la modale de confirmation doit s'ouvrir et RESTER ouverte
    await row.locator('button[type="submit"]').click();
    const confirmDialog = page.locator('#custom-confirm-dialog');
    await expect(confirmDialog).toBeVisible();
    await page.waitForTimeout(500);
    await expect(confirmDialog).toBeVisible();

    // 4. Annuler : l'espace doit toujours exister
    await confirmDialog.locator('#confirm-dialog-cancel').click();
    await expect(confirmDialog).toBeHidden();
    await expect(row).toBeVisible();

    // 5. Cliquer à nouveau sur Supprimer puis confirmer : l'espace disparaît
    await row.locator('button[type="submit"]').click();
    await expect(confirmDialog).toBeVisible();
    await confirmDialog.locator('#confirm-dialog-ok').click();

    await expect(page.locator('table.admin-table tbody tr', { hasText: wsName })).toHaveCount(0);
  });
});
