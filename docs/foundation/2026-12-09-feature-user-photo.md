# Staff profile photo

## 1. Description

**Requested:** add a photo for each user, stored in the users table, using the public disk.

**Delivered:**
- a nullable `users.photo_path` column;
- upload, replace and remove on the profile page, with files stored on Laravel's `public` disk (`storage/app/public`, served through the `public/storage` link);
- the photo, or the first letter of the name when there is none, shown in the menu (desktop and mobile), the staff list and the profile form.

**Status:** Completed.

## 2. Edited files

- `database/migrations/2026_12_09_000006_add_photo_path_to_users_table.php` (new): nullable `photo_path` after `email`.
- `app/Services/UserPhotoService.php` (new): `replace()` and `remove()` on the `public` disk under `users/photos/`. The old file is deleted only after the new path is saved. Since the security review (2026-12-09), every upload is re-encoded with GD in its own format (JPEG quality 85, PNG, WebP quality 85), so EXIF data (GPS location, device, time) and PNG text chunks are never stored; a JPEG's EXIF orientation is applied first. An image GD can't read is refused ("This image could not be read. Try another JPG, PNG or WebP file.").
- `app/Models/User.php`: `photoUrl()` and `initial()`. `photo_path` is not fillable.
- `app/Http/Requests/ProfileUpdateRequest.php`:
  - `photo`: `nullable|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:max_width=4000,max_height=4000`;
  - `remove_photo`: boolean.
- `app/Http/Controllers/ProfileController.php`: fills only `name` and `email`, then calls `UserPhotoService`.
- `app/Services/StaffService.php`: the staff list now selects `photo_path`.
- `resources/views/components/user-avatar.blade.php` (new): the photo with the user's name as its `alt` text, or the initial.
- `resources/views/profile/partials/update-profile-information-form.blade.php`: multipart form, file input, preview and the "Remove photo" checkbox.
- `resources/views/layouts/navigation.blade.php`, `resources/views/staff/index.blade.php`: show the avatar.
- `lang/ar.json`, `lang/ar/validation.php`: three new strings and the `photo` field name.
- `tests/Feature/ProfileTest.php`: 10 tests added.
- `docs/FEATURE.md`: C.4 and the `users` table.

## 3. Relevant files

- `config/filesystems.php`: the `public` disk (`storage/app/public`; URL `APP_URL/storage`) and the `public/storage` link.
- `.gitignore`: `/public/storage` is ignored. Uploaded files are not committed.

## 4. Calls and call workflow

`PATCH /profile` (`profile.update`, `web`, `auth`, multipart) → `ProfileUpdateRequest` → `ProfileController@update`, which:
1. saves name and email;
2. if a photo was sent, calls `UserPhotoService::replace()`: `store('users/photos', 'public')`, then saves `photo_path`, then deletes the old file;
3. otherwise, if `remove_photo` is set, calls `UserPhotoService::remove()`;
4. redirects to `profile.edit`.

Views read `User::photoUrl()`, which returns `Storage::disk('public')->url($path)`.

## 5. Affected features

| Feature | Effect | Regression risk |
|---|---|---|
| C.4 User Accounts (profile) | Upload, replace and remove a photo | Low: all the old profile tests pass |
| C.7 Staff Management | Avatar in the list | Low |
| Layout (menu) | Avatar beside the name | Low: every page renders it; the full suite passes |

## 6. Implementation guide

- **Validation:** only raster images are accepted: JPG, PNG and WebP. SVG is refused because it can carry scripts, and GIF isn't listed. Limits are 2 MB and 4000×4000 px.
- **File names:** Laravel stores each upload under a random name, so the original file name is never used and path tricks don't work.
- **Write order:** the new file is saved before the old one is deleted, and `deleteFile()` only deletes paths under `users/photos/`.
- **No mass assignment:** `photo_path` can't be posted directly; a test checks this.
- **Who changes a photo:** each staff member sets their own. Admins don't upload photos for others; that could be added later to the staff form.
- **URL:** photo URLs come from `APP_URL` (`filesystems.disks.public.url`), so `APP_URL` must match the address the app runs on. With a different port, images won't load.

## 7. Debugging guide

| Symptom | Cause and fix |
|---|---|
| Photo shows as broken (404) | `public/storage` link is missing: run `php artisan storage:link` (done locally on 2026-12-09) |
| Photo URL points to the wrong host or port | `APP_URL` doesn't match the real address |
| "The photo field must be an image." | Wrong type, over 2 MB, or over 4000 px |

- Tests: `vendor/bin/phpunit tests/Feature/ProfileTest.php`.

## 8. User guide

The steps are given in Arabic in the chat. In short: Profile → Photo → choose a file → Save. To delete the photo, tick "Remove photo" and Save.

## 9. Tasks / tickets

- [x] Migration run on the local PostgreSQL database; `php artisan storage:link` created `public/storage`.
- [x] Tests: `vendor/bin/phpunit tests/Feature/ProfileTest.php` 15/15. Full suite `vendor/bin/phpunit`: 555/555, 2915 assertions. `vendor/bin/pint --test` passes.
- [x] Browser check (scratch SQLite, Arabic):
  - an upload is stored under a random name and served from `/storage/...` with status 200;
  - an SVG is refused, with Arabic messages;
  - removing the photo deletes the file and shows the initial instead.
- [x] Metadata stripped on upload (security review Low, owner approved 2026-12-09). Tests `test_jpeg_metadata_is_stripped_and_orientation_applied` and `test_png_text_chunks_are_stripped`.
- [ ] Photos are still public to anyone with the (random, unguessable) link; serving them only to signed-in staff would need a private disk and a route. Not requested.
- [ ] On deploy: run `php artisan storage:link` on the server, and make sure the web server can write to `storage/app/public`.
- [ ] Optional: let the Admin set a photo from staff management. Not requested.
