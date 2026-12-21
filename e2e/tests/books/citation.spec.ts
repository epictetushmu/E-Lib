import { expect, test } from '../../fixtures';
import { BookDetailPage } from '../../pages/BookDetailPage';

// The formatting rules themselves are checked by `cd frontend && npm test` (scripts/citation-check.ts);
// this covers the dialog: open, switch format, download, close, copy.
test.describe('Citing a book', () => {
  // Headless Chromium leaves clipboard writes pending without the permission; Firefox/WebKit only need the click.
  test.beforeEach(async ({ context, browserName }) => {
    if (browserName === 'chromium') await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  });

  test('a guest gets APA, BibTeX and a RIS download from the Cite dialog', async ({ page, seededBook }) => {
    const detail = new BookDetailPage(page);
    await detail.openBook(seededBook.id);

    await detail.citeButton.click();
    await expect(detail.citeDialog).toBeVisible();
    // Seeded with author "QA Test Author" and no year.
    const url = `${new URL(page.url()).origin}/books/${seededBook.id}`;
    await expect(detail.citeOutput).toHaveText(`Author, Q. T. (n.d.). ${seededBook.title}. ${url}`);
    await expect(detail.citeOutput.locator('i')).toHaveText(`${seededBook.title}.`);

    await detail.citeFormat('RIS');
    const [download] = await Promise.all([
      page.waitForEvent('download'),
      detail.citeDialog.getByRole('button', { name: 'Download .ris' }).click(),
    ]);
    expect(download.suggestedFilename()).toMatch(/\.ris$/);
    const chunks: Buffer[] = [];
    for await (const chunk of await download.createReadStream()) chunks.push(chunk as Buffer);
    const ris = Buffer.concat(chunks).toString('utf8');
    expect(ris).toContain('TY  - BOOK\r\n');
    expect(ris).toContain(`TI  - ${seededBook.title}\r\n`);
    expect(ris).toContain(`UR  - ${url}\r\n`);
    expect(ris).toMatch(/ER {2}- \r\n$/);

    await page.keyboard.press('Escape');
    await expect(detail.citeDialog).toBeHidden();
    await expect(detail.citeButton).toBeFocused();

    await detail.citeButton.click();
    await detail.citeFormat('BibTeX');
    await expect(detail.citeOutput).toContainText('@book{authortest,');
    await expect(detail.citeOutput).toContainText(`title = {${seededBook.title}}`);
    await expect(detail.citeOutput).toContainText('author = {Author, QA Test}');

    // Copying closes the dialog, so the toast isn't hidden under its backdrop.
    await detail.citeDialog.getByRole('button', { name: 'Copy' }).click();
    await expect(detail.citeDialog).toBeHidden();
    await expect(page.getByTestId('toasts')).toContainText('BibTeX citation copied');
  });
});
