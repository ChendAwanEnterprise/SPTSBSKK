# Directory import templates

Templates for loading the M2 directory (PPD, schools, sports, PLD). Fill them in Excel and save as `.xlsx` or `.csv`. Only the first sheet is read, and the first row must be the headers. Header names are not case-sensitive ("Kod Sekolah" works the same as `kod_sekolah`). The example row in each template is fictitious: replace it.

Import in this order:

| # | File | Command type | Required columns | Optional columns |
|---|---|---|---|---|
| 1 | `1-ppd.csv` | `districts` | negeri, ppd | kod_ppd |
| 2 | `2-sekolah.csv` | `schools` | kod_sekolah, nama_sekolah, negeri, ppd | peringkat, jenis, alamat, poskod, bandar, latitud, longitud, aktif |
| 3 | `3-sukan.csv` | `sports` | nama_sukan | kod_sukan, aktif |
| 4 | `4-pld.csv` | `plds` | kod_sekolah, sukan | kod_pld, aktif |

Step 1 is optional: the school import creates any PPD that is missing and lists them, so typos can be spotted.

## Running an import

Every import is a **dry run** first. It checks every row and reports what would change, without saving anything:

```powershell
php artisan directory:import schools path\to\sekolah.xlsx
```

When the report is clean, save it:

```powershell
php artisan directory:import schools path\to\sekolah.xlsx --commit
```

## Rules

- **All or nothing.** If any row has an error, nothing is saved. Errors are listed with their spreadsheet row number.
- **Safe to re-run.** Rows are matched on a natural key, so importing the same file twice changes nothing:
  - PPD: negeri + ppd
  - Schools: kod_sekolah
  - Sports: kod_sukan, or the name
  - PLD: school + sport
- **Missing vs blank.** An optional column that is left out of the file keeps the values already in the system. A column that is present but blank clears the value.
- **negeri** accepts the usual spellings: "WP Kuala Lumpur", "W.P. Kuala Lumpur", "Kuala Lumpur", "Pulau Pinang", "Penang", or ISO codes such as `MY-14`.
- **ppd** may include or leave out the "PPD" prefix. Names are stored in upper case.
- **poskod** keeps leading zeros, even when Excel has dropped them (1000 becomes 01000).
- **latitud / longitud** must both be filled or both be blank, and must fall inside Malaysia. This catches swapped columns.
- **aktif** accepts YA / TIDAK (also 1/0, Y/N). Blank means active.
- **PLD** rows must refer to schools and sports that are already imported, so a typo is reported instead of creating a wrong record.
