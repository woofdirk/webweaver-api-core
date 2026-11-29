# Data files

- `common-passwords.txt` — the passwords of 10 characters or more from SecLists'
  `Passwords/Common-Credentials/Pwdb_top-1000000.txt` (MIT License, © 2018 Daniel Miessler),
  lower-cased, sorted (byte order) and de-duplicated: 142 528 entries. Shorter ones are left out
  because the minimum length (10) already rejects them. Used by `Libraries/Auth/CommonPasswords` to refuse common passwords at
  registration and reset. Regenerate with:

  ```bash
  curl -sfL https://raw.githubusercontent.com/danielmiessler/SecLists/master/Passwords/Common-Credentials/Pwdb_top-1000000.txt \
    | awk 'length($0) >= 10' | tr 'A-Z' 'a-z' | LC_ALL=C sort -u > common-passwords.txt
  ```
