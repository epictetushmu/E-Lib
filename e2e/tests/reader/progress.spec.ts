import { expect, test } from '../../fixtures';
import { HomePage } from '../../pages/HomePage';
import { ReaderPage } from '../../pages/ReaderPage';
import { READER_PDF } from '../../support/samplePdf';

test.describe('Reader: progress saved on the server', () => {
  test('reopens at the last page and offers it under Continue reading', async ({ reader: { page }, readerBook }) => {
    const reader = new ReaderPage(page);
    const home = new HomePage(page);

    await test.step('read up to page 5', async () => {
      await reader.open(readerBook.id);
      const saved = reader.waitForProgressSave(5);
      await reader.goToPage(5);
      expect((await saved).ok()).toBe(true);
    });

    await test.step('reopening the book goes back to page 5', async () => {
      await reader.open(readerBook.id);
      await expect(reader.currentPageInput).toHaveValue('5');
    });

    await test.step('Home lists it with its progress and links back into the reader', async () => {
      await home.open();
      const card = home.continueReadingCard(readerBook.id);
      await expect(home.readingProgress(card)).toHaveAccessibleName(`Read to page 5 of ${READER_PDF.pages}`);

      await card.click();

      await expect(page).toHaveURL(new RegExp(`/read/${readerBook.id}\\?page=5$`));
      await expect(reader.currentPageInput).toHaveValue('5');
    });
  });

  test('guests see no Continue reading row', async ({ page }) => {
    const home = new HomePage(page);
    await home.open();

    await expect(home.featuredSection).toBeVisible();
    await expect(home.continueReading).toHaveCount(0);
  });
});
