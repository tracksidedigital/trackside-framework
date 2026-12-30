# Trackside Framework

Trackside Digital's CSS framework for WordPress. Set each site's colours, fonts and spacing under Settings > Trackside Framework.

It stays off while Automatic.css is active, so it can be set up before switching.

## Releasing an update

1. Change the version in `trackside-framework.php` (the header and `VERSION`).
2. Publish a GitHub release tagged with the version number, with `trackside-framework.zip` attached.
3. Update `version`, `download_url` and the changelog in `update.json` on `main`.

Sites then show the update under Plugins, or straight away with "Check for updates".
