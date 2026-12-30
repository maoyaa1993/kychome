# kychome — KYC Home / KYC之家

Static site source for **kychome.com** — local nominee directors and KYC compliance for companies going global (HK · SG · UK · US · AE).

## Structure

| Path | Page |
|---|---|
| `index.html` | 中文首页 · `/` |
| `en/index.html` | English home · `/en/` |
| `services/nominee-director/hong-kong/index.html` | 香港本地董事服务页 |
| `en/recruit/index.html` | English recruiting hub for local nominee directors |

Shared: `assets/site.css`, `assets/favicon.svg`, `assets/mark.svg`. No build step — plain HTML/CSS, served as-is.

## Notes

- Canonical host: `https://kychome.com/` — hreflang pairs `zh-Hans` / `en` / `x-default` between `/` and `/en/`.
- Figures and jurisdiction details on the pages are illustrative and must be verified before launch.
- `en/recruit/index.html` form is a placeholder (`action="#"`) — wire it to an inbox or CRM before launch.
