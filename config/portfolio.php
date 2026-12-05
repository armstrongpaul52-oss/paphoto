<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Site
    |--------------------------------------------------------------------------
    |
    | The name and description shown in the site header, page titles and
    | search engine results.
    |
    */

    'name' => 'Paul Armstrong Photography',

    'short_name' => 'paphoto',

    'tagline' => 'People · Wildlife · Travel',

    'description' => 'Photography by Paul Armstrong: people, wildlife and travel.',

    /*
    |--------------------------------------------------------------------------
    | Social media
    |--------------------------------------------------------------------------
    |
    | The profiles linked from the menus, footer and About page. The SOCIAL_*
    | values override the addresses below (on Laravel Cloud, set them as
    | environment variables, because .env is not deployed). A profile that is
    | set to an empty value is hidden.
    |
    */

    'social' => [
        'Facebook' => env('SOCIAL_FACEBOOK', 'https://www.facebook.com/paularmstrongphoto'),
        'Flickr' => env('SOCIAL_FLICKR', 'https://www.flickr.com/photos/paphotouk/'),
        'Instagram' => env('SOCIAL_INSTAGRAM', 'https://www.instagram.com/paphotouk/'),
        '500px' => env('SOCIAL_500PX', 'https://500px.com/p/strongs'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Images
    |--------------------------------------------------------------------------
    |
    | Images are stored on Cloudflare R2. They go to the disk named in
    | MEDIA_DISK or, when that is empty, to the default disk if it is an S3
    | disk (as it is on Laravel Cloud once a bucket is attached), and
    | otherwise to the "s3" disk set up with the AWS_* settings in .env.
    |
    | A bucket without a public url (AWS_URL) is private, so its images are
    | served with signed urls. MEDIA_SIGNED_URLS forces signed (true) or plain
    | (false) urls when that guess is wrong. A signed url is valid for at most
    | the number of minutes below and for at least half of it, and it stays the
    | same within each half so that browsers can cache the image.
    |
    */

    'media' => [
        'disk' => env('MEDIA_DISK'),
        'signed_urls' => env('MEDIA_SIGNED_URLS'),
        'url_lifetime' => (int) env('MEDIA_URL_LIFETIME', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Image downloads
    |--------------------------------------------------------------------------
    |
    | By default visitors cannot save images from the public pages: right-click
    | and drag are blocked and a copyright message is shown instead. Set
    | ALLOW_DOWNLOADS=true to switch that off and add a Download button to the
    | lightbox. This is a deterrent only; anything shown in a browser can still
    | be captured, for example with a screenshot.
    |
    */

    'downloads' => [
        'enabled' => (bool) env('ALLOW_DOWNLOADS', false),
    ],

    'uploads' => [
        'max_size_kb' => 51200,
        'extensions' => ['jpg', 'jpeg', 'png', 'webp'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Administrator
    |--------------------------------------------------------------------------
    |
    | The account created by the database seeder. When no email or password is
    | set, no administrator is seeded; use `php artisan portfolio:make-admin`.
    |
    */

    'admin' => [
        'name' => env('ADMIN_NAME', 'Paul Armstrong'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

];
