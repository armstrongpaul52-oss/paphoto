# paphoto for Lightroom Classic

A publish service that keeps Lightroom Classic and the website in step: upload, edits and deletes.
It works with Lightroom **Classic** only. Lightroom (the cloud version) has no plug-in support.

## Install

1. On the website, sign in as an admin and open **Settings > API tokens**. Create a token and copy it
   (it is only shown once), and note the site address shown on that page.
2. In Lightroom Classic choose **File > Plug-in Manager… > Add**, and pick the folder
   `lightroom/paphoto.lrplugin` of this project. It should show as *Enabled*.
3. In the **Library** module, find **Publish Services** in the left panel, click **Set Up…** next to
   *paphoto*, enter the site address and the token, and press **Connect and load galleries**.
   It should answer "Connected as … N galleries found." Press **Save**.
4. Under *paphoto*, right-click and choose **Create Published Collection…**. Give it a name and choose
   the gallery it publishes to (a collection named like a gallery picks that gallery by itself), or
   choose **＋ Create a new gallery…** (see below).

## What it does

| In Lightroom | On the website |
| --- | --- |
| Drag photos into a collection and press **Publish** | The images are uploaded to the collection's gallery with their title and caption. The date taken and camera details are read from the image's EXIF data. |
| Edit a published photo (develop settings, title, caption) and press **Publish** | The image file is replaced and the title, description and gallery updated. The SKU stays the same. |
| Remove a photo from a collection and press **Publish** | The image is deleted from the website. |
| Change the gallery in the collection's **Edit Published Collection** window | The photos that were already published move to the new gallery. |
| Choose **＋ Create a new gallery…** in the collection window and save | The gallery is created on the website, and the collection publishes to it. |
| Type a password in the collection window and save | A new gallery becomes a hidden client gallery, or the password of the chosen gallery is replaced. |
| Tick **Remove the password and make this gallery public** and save | The password is removed and the gallery appears on the site as a public one. |
| **Library > Plug-in Extras > Pull changes from paphoto** | Titles and descriptions edited on the website are copied into Lightroom, and photos deleted from the website are offered for removal from their collections. |

The Lightroom **title** becomes the website title (the file name is used when there is none), and the
Lightroom **caption** becomes the website description.

### How "pull" decides what to copy

After every publish and pull the plug-in remembers the title and description both sides agreed on.

- Changed on the website only: copied into Lightroom after you confirm.
- Changed in Lightroom only: left alone. Publish to send it.
- Changed in both places: reported and never overwritten. Fix it by hand in one place, then publish or pull.

Copied text marks the photo as modified in Lightroom, so it appears under *Modified Photos to Re-Publish*.
Publishing it again only re-sends the same text.

## Galleries and passwords

In **Create Published Collection…** or **Edit Published Collection…**:

- **Create a new gallery:** give it a name and a code of two to six capital letters or digits (for example
  `PEO`). The code starts every image SKU and cannot be changed later. Leave the password empty for a public
  gallery, or type one (at least 6 characters) for a client gallery.
- **Change a password:** choose the gallery, type the new password and save. Leaving the box empty keeps the
  current password.
- **Remove a password:** choose the gallery and tick **Remove the password and make this gallery public**. The
  tick box only shows for galleries that have a password. A gallery list entry marked *(password)* is protected.

Things to know:

- The password is only sent when you save the window. The plug-in empties the password box then, so it is
  not kept in the collection's settings. The website stores only a hash and never sends the password back.
- Passwords are only sent to an `https://` address (plain `http://` is accepted for `localhost`, `127.0.0.1`
  and `*.test` while developing). Otherwise the plug-in warns and sends nothing.
- Lightroom's windows give no way to show a failure inside the window. Problems (a code that is already taken,
  a password that is too short) appear in a message after you press **Save**. The gallery is then not
  created: open **Edit Published Collection…** again, fix the entry and save.
- Deleting a gallery is only possible on the website (Admin > Galleries).
- The website API is `POST /api/v1/galleries` and `PATCH /api/v1/galleries/{id}`. The password is removed only
  by `remove_password: true`; an empty password never opens a gallery.

## Export settings

Open the service's settings (**Edit Settings…**) to choose the JPEG quality and image size.
Keep **Metadata > Include: All** so that the date taken and camera details reach the website.
Each image may be at most 50 MB.

## Limits

- Images added on the website are not imported into Lightroom.
- Deleting a collection (or the whole service) in Lightroom does not delete anything on the website.
  Remove the photos from the collection first, publish, and then delete the collection.
- Moving a photo to another gallery by dragging it between collections uploads a second copy.
  Change the gallery of the collection, or edit the photo's gallery on the website, instead.
- Everything runs on your computer. Nothing is sent anywhere except the site you entered.

## Development

The plug-in is plain Lua. The JSON helper and the website client have tests that run outside Lightroom:

```
luajit lightroom/tests/test_json.lua
luajit lightroom/tests/test_api.lua
```

The website side is the API in `routes/api.php` (tests in `tests/Feature/Api`).
Lightroom's own functions (`LrHttp`, `LrView`, the publish service callbacks) cannot be run outside
Lightroom, so those parts are only checked for syntax.
