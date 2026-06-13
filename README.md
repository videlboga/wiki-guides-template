# wiki-guides-template

Bitrix CMS component overrides for the wiki/guides section on 1-sloy.ru.

## Files

- `wiki_to_html.php` — Bambu Lab Wiki → HTML converter (deployed to `/agent_scripts/`)
- `result_modifier.php` — Post-processing for news.detail component (deployed to `templates/wiki-guides/components/bitrix/news.detail/news/`)
- `template.php` — Detail page template (deployed to same directory)

## Deployment

These files are deployed to the 1-sloy.ru server via rsync from the git repo.
