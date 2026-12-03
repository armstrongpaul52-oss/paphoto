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
   the gallery it publishes to (a collection named like a gallery picks that gallery by itself).

## What it does

| In Lightroom | On the website |
| --- | --- |
| Drag photos into a collection and press **Publish** | The images are uploaded to the collection's gallery with their title and caption. The date taken and camera details are read from the image's EXIF data. |
| Edit a published photo (develop settings, title, caption) and press **Publish** | The image file is replaced and the title, description and gallery updated. The SKU stays the same. |
| Remove a photo from a collection and press **Publish** | The image is deleted from the website. |
| Change the gallery in the collection's **Edit Published Collection** window | The photos that were already published move to the new gallery. |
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
