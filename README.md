# eugene-erg/uploads

Takes files by pieces, and goes on after a break. A file stays only if your transaction does: keep it together with the row that speaks of it, and there will be no photo without a row, and no row without its photo.

```bash
composer require eugene-erg/uploads
```

PHP 8.3+, any PSR-7, PSR-15 and PSR-17. The protocol is [tus 1.0](https://tus.io/protocols/resumable-upload), so there is a ready client for every platform.

## How a file goes

1. The client sends the file by pieces to an address of yours. After a break it asks how much has come, and goes on from there.
2. When all of it is here, the client sends you the name of the file, in a form or in a command.
3. You look what the file is, and keep it in your transaction.
4. What nobody has kept in a week is removed.

```php
use EugeneErg\Uploads\{Disk, Limits, TusHandler, Uploads};

$uploads = new Uploads($records, new Disk('/srv/shop/files'), $clock, new Limits(size: 10 * 1024 * 1024));

$handler = new TusHandler($uploads, $owners, $responses);   // give it "/files" and all that is under it
```

```php
$file = $uploads->ready($user->id, $form->photo) ?? throw new NoSuchFile();

if (!in_array($uploads->type($file->id), ['image/jpeg', 'image/png', 'image/webp'], true)) {
    throw new NotAPhoto();
}

$database->transaction(function () use ($uploads, $file, $ad): void {
    $uploads->keep($file);
    $this->photos->add($ad, $file->id);        // the id is what you remember
});
```

| | |
|---|---|
| `ready($owner, $name)` | the file that has come whole and is not kept yet, or `null` |
| `keep($file)`, `keep($id)` | it stays; in the transaction with your data. `Refused`, when it is not here any more |
| `drop($id)` | nobody needs a kept file; in the transaction that removes the row |
| `type($id)` | what it is by its content |
| `open($id)` | a stream of it |
| `forget()` | removes what was not kept in time and what was dropped. Call it every day |

The name is what the client has given as `name` in `Upload-Metadata`, so that it can speak of the file before it has come. Without one it is the last part of the address of the file.

## What it asks for

| Contract | Promises | Here |
|---|---|---|
| `Contracts\Records` | what files there are. Keep them in the database of your data: `keep()` is a part of your transaction only there | `Testing\MemoryRecords`, for tests |
| `Contracts\Bytes` | the files themselves | `Disk` |
| `Contracts\Owners` | who brings a file: `null` is a guest, and he brings nothing | |
| `Contracts\Shrinker` | makes images smaller. Only for `SmallerCopies` | `InterventionShrinker` |

`Testing\RecordsPromises` and `Testing\BytesPromises` hold the tests of these promises for PHPUnit: use the trait in a test of your own. What two processes do at one moment they do not check.

## Strangers send it

- **Believe nothing of what is said of the file.** Its type is told by `type()`, its name in your storage is made by the server.
- **The folder of `Disk` must not be one that the web server gives out.** A page of HTML sent by a stranger, and opened at your domain, does all that its reader may. Give the files by `FileResponses`, see below.
- **`Limits`** tell how large a file is, how much one owner may have waiting, and for how many days. The count is not locked, so several requests at one moment may go a little over it.

## Giving a file

```php
public function handle(ServerRequestInterface $request): ResponseInterface
{
    $photo = $this->photos->visible($user, $request) ?? throw new NoSuchPhoto();   // whether he may see it, you decide

    return $this->files->give($request, $photo->file);                             // FileResponses
}
```

Images are shown, and anything else is saved: a browser does not open it at your domain. Name other types, if you want them shown: `give($request, $id, [...FileResponses::IMAGES, 'application/pdf'])`. A file never changes, so a browser asks for it once.

**A video** is asked for by parts, and Safari plays none without them. `give()` answers `Range` by itself; only say that it is to be watched: `give($request, $id, FileResponses::VIDEOS)`. A part is read as it goes, and so is a whole file, so see that your emitter does not take the whole body into a string: a large video would not fit into the memory.

## Smaller copies

A phone takes photos of several megabytes, and a list of them is too heavy. `SmallerCopies` makes a copy when it is asked for first, and it is a file like others:

```php
$small = $this->copies->of($photo->file, 400) ?? throw new NoSuchPhoto();   // fits into 400×400

return $this->files->give($request, $small);
```

- **A copy lives as long as a file that nobody has kept**, `Limits::$days`. `forget()` removes it, and the next one who asks has it made again. There is nothing to remove when you `drop()` the photo.
- **A copy does not tell where the photo was taken**, and the file itself does: phones write the place into it. To strangers give copies only, a large one too: `of($id, 1600)`.
- **Choose a few sizes yourself**, and let nobody ask for any he likes: each is a work and a file.
- **There can be no copy** of what is no image, and of one that is too large: `canBeOf($id)` tells it before you keep the file, `of()` gives `null`.

They are made by a `Contracts\Shrinker`. The one here is `InterventionShrinker`, for it `composer require intervention/image` (4.4 and later); by default it needs `ext-gd` and writes WebP. It takes images up to 50 million pixels, and refuses those of 100 and 200 that some phones can take. One of 48 million asks for about 220 MB, and `memory_limit` does not count them. A photo of 12 million pixels takes about 85 MB and 0.2 s.

## Pieces

Let the client send pieces under 1 MB:

```js
new tus.Upload(file, { endpoint: '/files', chunkSize: 900_000, metadata: { name } })
```

By default nginx does not take a request over 1 MB, and gives PHP only a whole one: of a large piece that broke in the middle nothing would be left. Larger ones need `client_max_body_size`, and `post_max_size` of PHP.

A front on another domain needs these headers let in: `Tus-Resumable`, `Upload-Length`, `Upload-Metadata`, `Upload-Offset`, `X-HTTP-Method-Override`; and shown: `Location`, `Tus-Resumable`, `Upload-Offset`, `Upload-Length`, `Upload-Expires`.

Of the protocol there is not: a length that is told later, checksums and joining of files brought by parts at once.

## What is promised

Only a major version changes the classes without `@internal`: their methods and the names of the parameters, what goes through the address, and where `Disk` puts a file. What is in `Contracts` is for you to implement, so it gets no new methods in a minor version, and `Upload` no new fields. `Reason` may get new cases: have a `default` in your `match`. The traits of `Testing` may get new tests of what is promised already. The texts of the errors may change.

## Development

```bash
composer check   # code style, PHPStan at the highest level, tests, mutation tests
```

## License

MIT
