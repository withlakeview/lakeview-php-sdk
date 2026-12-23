# The release tool

`scripts/release.sh` runs release-please from this folder. Nothing here ships to Composer users: `.gitattributes` leaves `/scripts` out of the package.

## The packages are locked

`package-lock.json` names release-please and every package it needs by content hash. The script installs them with `npm ci --ignore-scripts`, so a package that differs from its hash fails the install and no package's install script runs.

To move to another version, change it in `package.json`, run `npm install --package-lock-only --ignore-scripts` in this folder and commit both files.

## The token

release-please uses its own GitHub token, so the packages it loads can reach this repository and nothing else. The script stops when `RELEASE_PLEASE_TOKEN` is missing or is not a fine-grained token. Create it once at https://github.com/settings/personal-access-tokens/new:

- Resource owner: `withlakeview`.
- Repository access: Only select repositories, `withlakeview/lakeview-php-sdk`.
- Repository permissions:
    - Contents, Read and write. Reads commits and files; creates the release branch, its commit, the tag and the GitHub release.
    - Pull requests, Read and write. Opens and updates the Release PR, sets its labels and comments on it.
    - Metadata, Read-only. GitHub adds it itself.
    - Nothing else, and no account permissions.
- Expiry: one year at most, with a reminder two weeks before.

Keep it in 1Password and pass it for the one command, so no file or shell profile holds it. With the item `release-please lakeview-php-sdk` and its field `RELEASE_PLEASE_TOKEN`:

```sh
RELEASE_PLEASE_TOKEN="$(op read 'op://<vault>/release-please lakeview-php-sdk/RELEASE_PLEASE_TOKEN')" scripts/release.sh
```

The script hands the token to release-please through a pipe, never as an argument, and removes it from the environment of every other command it starts. The `gh` commands in `scripts/release.sh` and `scripts/release-signoff.sh` use your `gh` login.
