import { test, expect } from '../../fixtures/base';

test.describe('Administration — Métriques & Navigation boostée', () => {
  test('navigation boostée depuis /admin/users vers /admin/metrics sans erreur CSP ni targetError', async ({ page }) => {
    await page.goto('/admin/users');
    await expect(page.locator('.admin-nav-tabs')).toBeVisible();

    await page.locator('.admin-nav-tabs a[href="/admin/metrics"]').click();

    await expect(page).toHaveURL(/\/admin\/metrics/);
    await expect(page.locator('#metrics-dashboard-container')).toBeVisible();
    await expect(page.locator('#activity-timeline-chart')).toBeVisible();
    await expect(page.locator('#storage-breakdown-chart')).toBeVisible();

    // Cliquer sur un filtre de période met à jour le conteneur sans htmx:targetError
    const sevenDaysPill = page.locator('.metrics-period-pill', { hasText: /7\s*(jours|days)/i });
    await expect(sevenDaysPill).toBeVisible();
    await sevenDaysPill.click();

    await expect(page.locator('.metrics-period-pill--active')).toContainText(/7\s*(jours|days)/i);
    await expect(page.locator('#metrics-dashboard-container')).toBeVisible();
  });

  test('filtrage par espace de travail dans /admin/metrics', async ({ page }) => {
    await page.goto('/admin/metrics');
    await expect(page.locator('#metrics-dashboard-container')).toBeVisible();

    const workspaceSelect = page.locator('#metrics-workspace-select');
    await expect(workspaceSelect).toBeVisible();

    const options = workspaceSelect.locator('option');
    const optionCount = await options.count();
    if (optionCount > 1) {
      const secondValue = await options.nth(1).getAttribute('value');
      if (secondValue !== null) {
        await workspaceSelect.selectOption(secondValue);
        await expect(page.locator('#metrics-dashboard-container')).toBeVisible();
        await expect(page.locator('#metrics-workspace-select')).toHaveValue(secondValue);
      }
    }
  });
});
