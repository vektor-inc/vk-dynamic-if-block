# VK Dynamic If Block

VK Dynamic If Block is a custom WordPress block, primarily designed for FSE, that allows users to display Innder Block based on specified conditions. With this block, you can show or hide Innder Block depending on various conditions, such as whether the current page is the front page, a single post, a specific Post Type, or other conditions.

## Develop

```
npm install
composer install
npm run build
```

Make zip
```
npm run build
npm run zip
```

## WordPress versions tested in CI

The PHPUnit workflow (`.github/workflows/test.yml`) tests each of the three most recent stable WordPress branches, specified by branch name (`X.Y`). The current targets are `7.2`, `7.1`, and `7.0`. Each branch name points to the first release of that branch (for example, `7.1` is WordPress 7.1.0), not to its latest patch release. They are not resolved to a newer patch automatically, so that test results are reproducible. The workflow fails if the started WordPress version does not exactly match the specified value.

When a new stable branch is released, replace the targets with the three latest branches. Do not include beta or RC releases. Before updating, confirm that each branch exists in the [official release list](https://wordpress.org/download/releases/) and as a tag of [WordPress/WordPress](https://github.com/WordPress/WordPress/tags). The tag name is `X.Y` (not `X.Y.0`). Update both `wp-versions` in `.github/workflows/test.yml` and this section.

CI does not start on its own. It runs on pull requests that have the `run-ci` label, which a person adds manually, and tests each target with PHP 8.4, 8.2, and 7.4 (9 combinations). The versions tested in CI do not indicate the minimum WordPress version supported for users (see `Requires at least` in `readme.txt`).