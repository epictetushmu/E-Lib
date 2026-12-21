import { expect, test } from '../../fixtures';
import { DashboardPage } from '../../pages/DashboardPage';
import { loginViaApi } from '../../support/api';
import { uniqueSuffix } from '../../support/testData';

// Statistics are admin-only on both layers: the `requireAdmin` router guard and the API itself.

test.describe('Statistics (/admin/stats)', () => {
  test('the stats API refuses guests and non-admins', async ({ request, registeredUser }) => {
    expect((await request.get('/api/v1/admin/stats')).status()).toBe(401);

    const { token } = await loginViaApi(request, registeredUser.email, registeredUser.password);
    const response = await request.get('/api/v1/admin/stats', { headers: { Authorization: `Bearer ${token}` } });
    expect(response.status()).toBe(403);
  });

  test('a search that finds nothing shows up under "Searches with no results"', async ({ adminPage, playwright, baseURL }) => {
    // Queries are logged lowercased, so search in lowercase to find it verbatim on the page.
    const query = `zz-no-such-book-${uniqueSuffix()}`;
    // A fresh context: the shared `request` fixture carries the admin session adminPage logged in with,
    // and admins' own searches aren't logged.
    const reader = await playwright.request.newContext({ baseURL });
    const search = await reader.get('/api/v1/catalog', { params: { q: query } });
    expect(search.ok()).toBeTruthy();
    await reader.dispose();

    const dashboard = new DashboardPage(adminPage);
    await dashboard.open();
    await dashboard.statsLink.click();

    await expect(adminPage).toHaveURL('/admin/stats');
    await expect(adminPage.getByRole('heading', { name: 'Statistics', level: 1 })).toBeVisible();
    await expect(adminPage.getByTestId('stats-tiles')).toBeVisible();
    await expect(adminPage.getByTestId('stats-zero-results')).toContainText(query);
  });
});
