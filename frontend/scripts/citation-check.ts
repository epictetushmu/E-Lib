// Self-check for src/utils/citation.ts: `npm test` (Node 22.18+ runs the TypeScript directly).
import assert from 'node:assert/strict'
import { apa, bibtex, ris } from '../src/utils/citation.ts'

const url = 'https://elib.example/books/0123456789abcdef01234567'
const text = (c: { before: string; title: string; after: string }) => c.before + c.title + c.after

const knuth = {
  title: 'The Art of Computer Programming',
  author: 'Donald Ervin Knuth, Jean-Paul Sartre',
  year: '1997',
  publisher: 'Addison-Wesley',
  isbn: '0-201-89683-4',
  categories: ['Algorithms', 'C & C++'],
}
assert.equal(
  text(apa(knuth, url)),
  `Knuth, D. E., & Sartre, J.-P. (1997). The Art of Computer Programming. Addison-Wesley. ${url}`,
)
assert.equal(apa(knuth, url).title, 'The Art of Computer Programming.')

// Three authors, semicolon "Family, Given" form, a single-name author.
assert.equal(
  text(apa({ title: 'X', author: 'Smith, John; Doe, J. R.; Plato', year: '2020' }, url)),
  `Smith, J., Doe, J. R., & Plato. (2020). X. ${url}`,
)
// Asides in parentheses are dropped.
assert.equal(text(apa({ title: 'X', author: 'I. Newton (dummy)', year: 2020 as unknown as string }, url)), `Newton, I. (2020). X. ${url}`)
// 21+ authors: first 19, ellipsis, last.
const many = Array.from({ length: 22 }, (_, i) => `A Name${i}`).join(', ')
assert.match(text(apa({ title: 'X', author: many }, url)), /Name18, A\., \. \. \. Name21, A\. \(n\.d\.\)/)

// No author / year / publisher; physical books cite no URL; the BookService placeholder isn't an author.
assert.equal(
  text(apa({ title: 'Ποίηση', author: 'Unknown Author', year: 0 as unknown as string, file_type: 'physical' }, url)),
  'Ποίηση. (n.d.).',
)
assert.equal(text(apa({ title: 'Why?', published_date: 'March 2001' }, url)), `Why? (2001). ${url}`)

// Greek survives; initials of Greek given names.
assert.equal(
  text(apa({ title: 'Η Οδύσσεια', author: 'Νίκος Καζαντζάκης και Γιώργος Σεφέρης', year: '1938' }, url)),
  `Καζαντζάκης, Ν., & Σεφέρης, Γ. (1938). Η Οδύσσεια. ${url}`,
)

assert.equal(
  bibtex({ ...knuth, title: '100% {Fun} & Games_2 ~ $x^2$ \\o/' }, url),
  `@book{knuth1997games2,
  author = {Knuth, Donald Ervin and Sartre, Jean-Paul},
  title = {100\\% \\{Fun\\} \\& Games\\_2 \\textasciitilde{} \\$x\\textasciicircum{}2\\$ \\textbackslash{}o/},
  year = {1997},
  publisher = {Addison-Wesley},
  isbn = {0-201-89683-4},
  keywords = {Algorithms, C \\& C++},
  url = {${url}}
}
`,
)
// Greek-only author/title: key falls back; UTF-8 kept in fields; empty fields omitted.
assert.equal(
  bibtex({ title: 'Η Οδύσσεια', author: 'Νίκος Καζαντζάκης', year: '1938', file_type: 'physical' }, url),
  '@book{book1938,\n  author = {Καζαντζάκης, Νίκος},\n  title = {Η Οδύσσεια},\n  year = {1938}\n}\n',
)

assert.equal(
  ris({ ...knuth, title: 'Multi\nline  title' }, url),
  [
    'TY  - BOOK',
    'AU  - Knuth, Donald Ervin',
    'AU  - Sartre, Jean-Paul',
    'TI  - Multi line title',
    'PY  - 1997',
    'PB  - Addison-Wesley',
    'SN  - 0-201-89683-4',
    'KW  - Algorithms',
    'KW  - C & C++',
    `UR  - ${url}`,
    'ER  - ',
    '',
  ].join('\r\n'),
)
assert.equal(
  ris({ title: 'Shelf book', file_type: 'physical', shelf_location: 'QA76 .K58' }, url),
  'TY  - BOOK\r\nTI  - Shelf book\r\nCN  - QA76 .K58\r\nER  - \r\n',
)

console.log('citation: all checks passed')
