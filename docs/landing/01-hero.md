---
view: components.packages.package-hero
badges:
  - label: Laravel Package
    color: blue
  - label: "{package.latestVersionLabel}"
    color: green
  - label: "{package.license} License"
    color: purple
  - label: "{package.downloadsShort}+ downloads"
    color: blue
  - label: AI Ready · Laravel Boost
    color: violet
eyebrow: "{package.name}"
title: Ratings that add up
highlight: on any model
buttons:
  - label: View Full Documentation
    href: "{card.docsUrl}"
    style: primary
    icon: arrow-right
  - label: View on GitHub
    href: "{package.githubUrl}"
    style: ghost
    external: true
install: "{card.install}"
labels:
  copy: Copy
  copied: Copied!
---

{package.name} lets any Eloquent model rate any other, once per rater, with a value on the scale you choose and an optional comment. One call creates or updates the rating and tells you which, and the average, count and distribution of a model's ratings come straight from the database. It is AI ready: `php artisan boost:install` teaches your coding agent the package through Laravel Boost.
