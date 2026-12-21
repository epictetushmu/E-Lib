import type { Book } from '@/types/book'

/**
 * Citations of a book in APA 7, BibTeX (@book) and RIS (TY BOOK), built from the book's own fields.
 * Pure: `url` is the book page, passed in (and only cited for PDFs — a physical book has no online copy).
 * Checked by `npm test` (scripts/citation-check.ts).
 */
export type CitableBook = Pick<Book, 'title' | 'author' | 'year' | 'published_date' | 'publisher' | 'isbn' | 'categories' | 'file_type' | 'shelf_location'>

interface Name {
  family: string
  given: string
}

const clean = (s: unknown): string => (typeof s === 'string' || typeof s === 'number' ? String(s) : '').replace(/\s+/g, ' ').trim()

/** BookService stores this when no author was given. */
const NO_AUTHOR = new Set(['', 'unknown author', 'unknown'])

/**
 * `author` is one string: "Given Family, Given Family" (how metadata lookups join authors), also accepting
 * "&" / "and" / "και", or "Family, Given; Family, Given" when it contains a semicolon.
 * ponytail: "Family, Given" without semicolons reads as two authors; no particle handling ("van", "de").
 */
export function parseAuthors(raw: string | undefined): Name[] {
  const author = clean(raw)
  if (NO_AUTHOR.has(author.toLowerCase())) return []
  const semicolons = author.includes(';')
  return author
    .split(semicolons ? /\s*;\s*/ : /\s*(?:,|&|\s(?:and|και)\s)\s*/)
    // Asides like "(ed.)" aren't part of the name.
    .map((name) => name.replace(/\s*\([^)]*\)\s*/g, ' ').trim())
    .filter(Boolean)
    .map((name) => {
      if (semicolons && name.includes(',')) {
        const [family, ...given] = name.split(',')
        return { family: family.trim(), given: given.join(' ').trim() }
      }
      const parts = name.split(' ')
      return { family: parts.pop() as string, given: parts.join(' ') }
    })
}

/** "Jean-Paul R." -> "J.-P. R."; Array.from so a non-BMP first letter isn't cut in half. */
function initials(given: string): string {
  return given
    .split(/[\s.]+/)
    .filter(Boolean)
    .map((part) =>
      part
        .split('-')
        .filter(Boolean)
        .map((p) => `${Array.from(p)[0].toLocaleUpperCase()}.`)
        .join('-'),
    )
    .join(' ')
}

/** First four-digit year in `year` (0 = none) or `published_date`. */
export function citationYear(book: CitableBook): string {
  return (clean(book.year).match(/\d{4}/) ?? clean(book.published_date).match(/\d{4}/) ?? [''])[0]
}

const citedUrl = (book: CitableBook, url: string) => (book.file_type === 'physical' ? '' : url)

/** Ends with a period unless it already ends with terminal punctuation. */
const sentence = (s: string) => (/[.?!]$/.test(s) ? s : `${s}.`)

/**
 * APA 7 reference split around the title, which is italic: `before + title + after` is the plain text.
 * "Family, G. G., & Family, G. (2020). *Title*. Publisher. https://…" — without an author the title leads.
 */
export function apa(book: CitableBook, url: string): { before: string; title: string; after: string } {
  const names = parseAuthors(book.author).map((n) => (n.given ? `${n.family}, ${initials(n.given)}` : n.family))
  // 1 author: A. 2-20: A, B, & C. 21+: the first 19, an ellipsis, then the last.
  const authors =
    names.length > 20
      ? `${names.slice(0, 19).join(', ')}, . . . ${names[names.length - 1]}`
      : names.length > 1
        ? `${names.slice(0, -1).join(', ')}, & ${names[names.length - 1]}`
        : (names[0] ?? '')
  const date = `(${citationYear(book) || 'n.d.'}).`
  const title = sentence(clean(book.title) || 'Untitled')
  const tail = [clean(book.publisher) && sentence(clean(book.publisher)), citedUrl(book, url)].filter(Boolean).join(' ')

  return authors
    ? { before: `${sentence(authors)} ${date} `, title, after: tail && ` ${tail}` }
    : { before: '', title, after: ` ${date}${tail && ` ${tail}`}` }
}

const TEX_ESCAPES: Record<string, string> = {
  '\\': '\\textbackslash{}',
  '{': '\\{',
  '}': '\\}',
  '&': '\\&',
  '%': '\\%',
  $: '\\$',
  '#': '\\#',
  _: '\\_',
  '~': '\\textasciitilde{}',
  '^': '\\textasciicircum{}',
}

/** One pass, so the braces of \textbackslash{} aren't escaped again. */
const tex = (s: string) => s.replace(/[\\{}&%$#_~^]/g, (c) => TEX_ESCAPES[c])

/** ASCII letters/digits only (accents dropped, Greek gone), lowercase: safe in any BibTeX key. */
const ascii = (s: string) => s.normalize('NFD').replace(/[^A-Za-z0-9]/g, '').toLowerCase()

/** "@book{knuth1997art, …}"; the key is first author's family name + year + first title word (4+ letters). */
export function bibtex(book: CitableBook, url: string): string {
  const names = parseAuthors(book.author)
  const year = citationYear(book)
  const title = clean(book.title)
  const word = title.split(' ').find((w) => ascii(w).length > 3) ?? ''
  const key = ascii(names[0]?.family ?? '') + year + ascii(word)

  const fields = [
    ['author', names.map((n) => tex(n.given ? `${n.family}, ${n.given}` : n.family)).join(' and ')],
    ['title', tex(title)],
    ['year', year],
    ['publisher', tex(clean(book.publisher))],
    ['isbn', tex(clean(book.isbn))],
    ['keywords', tex((book.categories ?? []).map(clean).filter(Boolean).join(', '))],
    // Not escaped: url is verbatim in biblatex / the url package.
    ['url', citedUrl(book, url)],
  ].filter(([, value]) => value)

  return `@book{${/^[a-z]/.test(key) ? key : `book${year}`},\n${fields.map(([k, v]) => `  ${k} = {${v}}`).join(',\n')}\n}\n`
}

/** RIS (CRLF lines, "TAG  - value"); one AU/KW line each. */
export function ris(book: CitableBook, url: string): string {
  const lines = [
    ['TY', 'BOOK'],
    ...parseAuthors(book.author).map((n) => ['AU', n.given ? `${n.family}, ${n.given}` : n.family]),
    ['TI', clean(book.title)],
    ['PY', citationYear(book)],
    ['PB', clean(book.publisher)],
    ['SN', clean(book.isbn)],
    ...(book.categories ?? []).map((c) => ['KW', clean(c)]),
    ['CN', book.file_type === 'physical' ? clean(book.shelf_location) : ''],
    ['UR', citedUrl(book, url)],
  ].filter(([, value]) => value)

  return [...lines, ['ER', '']].map(([tag, value]) => `${tag}  - ${value}`).join('\r\n') + '\r\n'
}
