# Barnee kit: install (Laravel Boost layout)

Copy the CONTENTS of this folder into your Laravel project root (next to `artisan`), then:

    php artisan boost:update

If "Barnee" does not appear in AGENTS.md afterwards, run `php artisan boost:install`
instead (choose guidelines + skills, and select OpenCode), then `php artisan boost:update`.

Files:
- .ai/guidelines/barnee.md          -> merged into AGENTS.md by Boost
- .ai/skills/campus-dating-ui/      -> installed as an agent skill by Boost
- PRODUCT_SPEC.md                   -> full spec (read by the agent)
- docs/bachs/                       -> put the Bachs.io docs here

Edit the sources in .ai/, never the generated AGENTS.md.
