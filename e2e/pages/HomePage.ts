import type { Locator, Page } from '@playwright/test';
import { BasePage } from './BasePage';
import { HeaderComponent } from './HeaderComponent';

export class HomePage extends BasePage {
  readonly header: HeaderComponent;
  readonly featuredSection: Locator;
  readonly continueReading: Locator;

  constructor(page: Page) {
    super(page);
    this.header = new HeaderComponent(page);
    this.featuredSection = page.getByTestId('featured-section');
    this.continueReading = page.getByTestId('continue-reading');
  }

  /** A book's card in the "Continue reading" row. */
  continueReadingCard(bookId: string): Locator {
    return this.continueReading.getByTestId(`book-card-${bookId}`);
  }

  /** The card's progress bar; its accessible name says the page ("Read to page 5 of 12"). */
  readingProgress(card: Locator): Locator {
    return card.getByRole('progressbar');
  }

  async open(): Promise<void> {
    await this.page.goto('/');
  }

  bookCardById(bookId: string): Locator {
    return this.page.getByTestId(`book-card-${bookId}`);
  }
}
