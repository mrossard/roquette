import { test as base, expect, type Page } from '@playwright/test';

interface CspWindow extends Window {
  __cspViolations?: string[];
}

export async function attachErrorGuards(page: Page): Promise<() => Promise<string[]>> {
  const violations: string[] = [];

  await page.addInitScript(() => {
    const win = window as CspWindow;
    win.__cspViolations = [];
    document.addEventListener('securitypolicyviolation', (event) => {
      win.__cspViolations?.push(
        `CSP violation: ${event.violatedDirective} blocked ${event.blockedURI || 'inline'}`,
      );
    });
  });

  page.on('pageerror', (err) => {
    violations.push(`PageError: ${err.message}`);
  });

  page.on('console', (msg) => {
    const text = msg.text();
    if (/Content[- ]Security[- ]Policy|htmx:targetError/i.test(text)) {
      violations.push(`Console(${msg.type()}): ${text}`);
    }
  });

  return async () => {
    const domViolations = await page
      .evaluate(() => (window as CspWindow).__cspViolations ?? [])
      .catch(() => [] as string[]);

    return [...violations, ...domViolations];
  };
}

export const test = base.extend({
  page: async ({ page }, use) => {
    const collectViolations = await attachErrorGuards(page);

    await use(page);

    const allViolations = await collectViolations();
    expect(allViolations, `Erreurs CSP/JS/HTMX détectées:\n${allViolations.join('\n')}`).toEqual([]);
  },
});

export { expect };
