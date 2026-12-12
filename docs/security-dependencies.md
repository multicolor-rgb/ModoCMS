# Bundled libraries and vulnerability checks

Modo CMS vendors its JavaScript/CSS dependencies so that a site works without a
CDN. The current bundle is:

| Library | Version in this release | Notes |
|---|---|---|
| TinyMCE | 6.8.3 | Check the TinyMCE security advisories before each release; upgrade the whole `admin/assets/vendor/tinymce/` tree. |
| CodeMirror | 5.x | The 5.x branch is maintenance-only. Review the CodeMirror 5 advisory list and plan a CodeMirror 6 migration. |
| Cropper.js | 1.x | MIT, see `admin/assets/vendor/cropperjs/LICENSE`. |
| GLightbox | 3.x | MIT, see `plugins/modo-gallery/assets/vendor/glightbox/LICENSE`. |
| Bootstrap / Bootstrap Icons | 5.3.8 / 1.11.3 | Re-download from the official release and update `assets/vendor/`. |
| PHPMailer | 6.x | Check the PHPMailer advisories; the library is in `core/vendor/PHPMailer/`. |

## Before a release

```bash
# List the bundled files and their hashes
find admin/assets/vendor assets/vendor plugins/modo-gallery/assets/vendor core/vendor \
  -type f -print0 | sort -z | xargs -0 sha256sum > /tmp/bundled-assets.sha256

# Check advisories
# - https://github.com/tinymce/tinymce/security/advisories
# - https://github.com/codemirror/codemirror5/security/advisories
# - https://github.com/PHPMailer/PHPMailer/security/advisories
```

Record the result in the release notes. Do not add a CDN link as a workaround:
update the vendored copy instead.
