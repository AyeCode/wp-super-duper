# REST Client and Helpers

The shared code an AyeCode product uses to talk to its own REST routes: a small
JavaScript client, `AyeCode.api`, and four PHP helper classes for the routes it
calls. They are one contract (error shape, fragment envelope, nonce behaviour),
which is why they ship together.

None of it refers to a block class. It lives in Super Duper because every
AyeCode product already requires the package.

| Part | Where |
|---|---|
| `AyeCode.api` | `assets/js/ayecode-api.js`, script handle `ayecode-api` |
| `AyeCode\SuperDuper\Rest\ClientAssets` | Registers the script and its settings |
| `AyeCode\SuperDuper\Rest\Permissions` | The Origin check for anonymous routes |
| `AyeCode\SuperDuper\Rest\Fragment` | The envelope for routes that return HTML |
| `AyeCode\SuperDuper\Rest\Signature` | Signs a value a page hands back to a route |

---

## Loading the client

Super Duper **registers** the `ayecode-api` handle on `init`, and again on
`wp_enqueue_scripts` and `admin_enqueue_scripts`, each at priority 1. It never
enqueues it. Registering on `init` covers a script printed before the enqueue
hooks run (a setup wizard, say): WordPress silently drops a script whose
dependency is not registered. List the handle as
a dependency of your own script and WordPress prints it only on the pages where
your script loads:

```php
add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_script( 'my-product', MY_PRODUCT_URL . 'assets/js/my-product.js', [ 'ayecode-api' ], MY_PRODUCT_VERSION, true );
} );
```

A bundle that is injected at runtime (a lazily loaded map, say) can run before
this deferred file. It waits for the client like this:

```js
if ( window.AyeCode && AyeCode.api ) {
    go();
} else {
    document.addEventListener( 'ayecode-api-ready', go );
}
```

The client fires `ayecode-api-ready` on `document` once, when it has loaded.

**A product must not ship against a Super Duper that lacks the client.** With an
older copy the handle is never registered, and every script that depends on it
is dropped from the page without an error. Raise the product's Composer floor
to the release that carries `src/Rest/`.

The script is registered for the footer with the `defer` strategy. WordPress
keeps the `defer` only when every script that depends on it can be deferred too,
so a blocking dependent still gets the client before it runs.

### Settings

Printed immediately before the client as `window.AyeCodeApiSettings`:

| Key | Value |
|---|---|
| `root` | `rest_url()`. `http://example.org/wp-json/`, or `http://example.org/index.php?rest_route=/` with plain permalinks |
| `nonce` | A `wp_rest` nonce when the user is logged in, an empty string when not |
| `nonceEndpoint` | `admin-ajax.php?action=rest-nonce`, as a full URL |

The nonce is empty for a logged-out visitor on purpose. That nonce is the same
string for every anonymous visitor, so it protects nothing, and on a cached page
it goes stale, after which REST answers every request with a 403. A route that
anonymous visitors call must not depend on a nonce: see
[`Permissions::public_request()`](#permissionspublic_request).

The client reads the settings on every call, not once at load.

---

## `AyeCode.api`

`window.AyeCode` is created if it does not exist and is never replaced. The file
is safe to load twice (two products, or two copies of the package): the first
`AyeCode.api` is kept.

Every method returns a promise.

| Method | Does |
|---|---|
| `request( path, options )` | The one real method. `options`: `method` (default `GET`), `query` (object), `body`, `headers` (object), `signal` (an `AbortSignal`) |
| `get( path, query )` | GET, with `query` as the query arguments |
| `post( path, body )` | POST |
| `put( path, body )` | PUT |
| `patch( path, body )` | PATCH |
| `delete( path, body )` | DELETE |
| `for( namespace )` | A client with the same seven methods, where every path is relative to `namespace` |

```js
AyeCode.api.get( 'geodir/v3/favorites', { page: 2 } );
AyeCode.api.post( 'geodir/v3/favorites', { post_id: 12 } );

// A product keeps a bound shortcut, so its code does not repeat the namespace.
GeoDir.api = AyeCode.api.for( 'geodir/v3' );
GeoDir.api.get( 'favorites', { page: 2 } );
```

### Paths and query arguments

`path` is `namespace/route`: no leading slash, no `/wp-json`. The client joins
it to `root`. With plain permalinks the route is itself a query argument, so
query arguments are appended with `&`:

```
http://example.org/wp-json/wp/v2/posts?per_page=2
http://example.org/index.php?rest_route=/wp/v2/posts&per_page=2
```

Never build a REST URL by hand, or the second form breaks.

In `query`, `null` and `undefined` values are left out, arrays are sent as
`key[]=1&key[]=2` and objects as `key[name]=value`.

### Bodies

| `body` is | Sent as |
|---|---|
| A plain object or an array | JSON, with `Content-Type: application/json` |
| `FormData` | As it is: `multipart/form-data`, the browser sets the header |
| `URLSearchParams` | As it is: `application/x-www-form-urlencoded` |
| A string or a `Blob` | As it is. Set `Content-Type` yourself in `options.headers` |

Send a form as `FormData` or `URLSearchParams`, not JSON, when anything on the
server reads `$_POST`. Captcha plugins do: they validate on `authenticate` and
find nothing in a JSON request.

```js
AyeCode.api.post( 'userswp/v3/login', new FormData( form ) );
```

A body given to a GET is ignored.

### What a call resolves with

The parsed JSON body. A `204` or `205` response resolves with `null`.

### What a call rejects with

Always the same thing: an `Error` (its `name` is `AyeCodeApiError`) with these
fields, and nothing else is ever thrown or rejected.

| Field | Meaning |
|---|---|
| `code` | The `WP_Error` code from the response body, or one of the three codes below |
| `message` | The server's message, or a generic English one |
| `status` | The HTTP status. `0` when there was no response |
| `data` | The `WP_Error` data, or `null` |
| `transport` | `true` when no usable answer arrived, `false` when the server answered with a `WP_Error` |

The client's own codes, all with `transport` set to `true`:

| Code | When | `status` |
|---|---|---|
| `ayecode_api_network` | The request could not be sent or got no response: offline, DNS, blocked by CORS or an extension | `0` |
| `ayecode_api_invalid_response` | A response arrived but was not usable: the body was not JSON (an HTML error page, a login interstitial, an empty body), or an error status came back as JSON with no `code` | The HTTP status |
| `ayecode_api_aborted` | The request was aborted through `options.signal` | `0` |

```js
AyeCode.api.post( 'userswp/v3/login', new FormData( form ) ).then( function ( body ) {
    window.location = body.redirect;
} ).catch( function ( error ) {
    if ( 'userswp_login_failed' === error.code ) {
        showMessage( error.message ); // The server said no, and said why.
    } else {
        form.submit();                // Anything else: let the browser do it.
    }
} );
```

**Fall back on any code you do not recognise as your own, not only on
`transport`.** A security plugin that blocks anonymous REST answers with a
well-formed `WP_Error` (`rest_forbidden`, `rest_not_logged_in`, or a code of its
own), which the client cannot tell from a real answer. `transport` is for
choosing what to tell the user ("check your connection" against the server's own
message).

An aborted request also has `transport` set to `true`. If you abort requests
yourself (a search box that cancels the previous lookup), check for
`ayecode_api_aborted` first and do nothing.

### Nonces

- `X-WP-Nonce` is sent only when `nonce` in the settings is not empty, which
  means only for a logged-in user. The client owns this header: one passed in
  `options.headers` is replaced.
- On a 403 with the code `rest_cookie_invalid_nonce` the client fetches
  `nonceEndpoint` once, stores the new nonce in `AyeCodeApiSettings.nonce` and
  sends the request again. Requests that fail together share one refresh.
- If the refresh gives no nonce, gives the nonce that was just rejected, or
  the new nonce is rejected too, the request is sent again once **with no
  nonce**, as an anonymous request, and later requests on the page stay
  anonymous. This covers a session that has ended, and a visitor served a page
  cached while a logged-in user viewed it: WordPress registers the refresh
  action for logged-in users only, so the endpoint answers `0` with a 400.
- A request gets one refresh and one try with no nonce at most. A failure after
  that is rejected as it came.
- Requests are sent with `credentials: 'same-origin'`.

After a login or a logout through REST, redirect or reload. The nonce on the
page belonged to the previous session.

---

## PHP helpers

Namespace `AyeCode\SuperDuper\Rest`. All methods are static. The classes are
autoloaded from `plugins_loaded` priority 2, so they are available in every
`rest_api_init` callback.

### `Permissions::public_request()`

```php
public static function public_request( $request = null ) // true|WP_Error
```

The permission check for a route that anonymous visitors may call. Returns
`true`, or a `WP_Error` with code `ayecode_rest_forbidden_origin` and status
`403` when the request carries an `Origin` header that
[`is_allowed_http_origin()`](https://developer.wordpress.org/reference/functions/is_allowed_http_origin/)
rejects. A request with no `Origin` header is allowed, with one exception: a GET
that asks to be run as another method (`?_method=POST` or the
`X-HTTP-Method-Override` header) is refused, because a browser sends no `Origin`
on a cross-site GET and WordPress would run it as a POST.

It takes the argument WordPress passes to a `permission_callback`, so it can be
used directly:

```php
use AyeCode\SuperDuper\Rest\Permissions;

register_rest_route( 'userswp/v3', '/render/login-form', [
    'methods'             => 'GET',
    'callback'            => [ $this, 'render_login_form' ],
    'permission_callback' => [ Permissions::class, 'public_request' ],
] );
```

Why this and not a nonce: browsers always send `Origin` on a cross-site `fetch`
POST, so another site's page cannot leave it out, while mobile apps and
server-side integrations send none and keep working. It stops cross-site posts,
login CSRF included, and it never goes stale on a cached page.

- It is **not** bot protection, and there is no rate limiting helper here. A
  route that can be abused relies on a captcha where the product offers one,
  and on the site's security plugin or firewall. A rate limit for public
  routes is planned as a separate helper: see `roadmap.md`.
- It is not a capability check. A route that changes data for a logged-in user
  still checks `current_user_can()`, and gets its CSRF protection from the nonce
  REST cookie authentication enforces.
- The site's own home and site URLs are allowed, on `http` and `https`. Add
  others with core's `allowed_http_origins` filter.
- The site's own origin is matched with its port. Core compares the host
  alone, which refuses a site served on `localhost:8080` or any other port of
  its own.
- `Origin: null` (a sandboxed frame, some redirects) is a header that is not
  allowed, so it is refused. A site that sends `Referrer-Policy: no-referrer`
  makes browsers send `Origin: null` on its own same-origin POSTs, so anonymous
  POST routes answer 403 there. A form with a native fallback is unaffected. A
  route without one is not, and such a site has to relax that header.
- When `$request` has an `Origin` header that one is checked. Otherwise the
  header of the HTTP request is, through `get_http_origin()`.

### `Signature`

```php
public static function sign( string $payload, string $purpose ): string
public static function verify( string $payload, string $signature, string $purpose ): bool
```

For a value the server prints into a page and a route reads back: the layout a
block re-renders with, the recipient of a contact form. It travels through the
browser, so a visitor could change it. `sign()` returns an HMAC-SHA256 of the
payload made with the site's salt, and `verify()` refuses a payload that no
longer matches.

```php
use AyeCode\SuperDuper\Rest\Signature;

// When the block is rendered.
$settings = wp_json_encode( [ 'to' => 'site', 'post_id' => 12 ] );
printf(
    '<input type="hidden" name="settings" value="%1$s"><input type="hidden" name="signature" value="%2$s">',
    esc_attr( $settings ),
    esc_attr( Signature::sign( $settings, 'myproduct_contact' ) )
);

// In the route.
if ( ! Signature::verify( (string) $request['settings'], (string) $request['signature'], 'myproduct_contact' ) ) {
    return new \WP_Error( 'myproduct_bad_settings', __( 'This form is out of date. Reload the page and try again.', 'my-product' ), [ 'status' => 400 ] );
}
```

- **Use it in place of a nonce on a visitor route.** A logged-out nonce is the
  same for everyone, expires on a cached page and does not say whether the
  value was altered. A signature has none of those problems.
- **Verify the string as it arrived**, then decode it. The signature covers the
  exact bytes that were signed.
- **Give each route its own purpose.** The purpose is part of what is signed, so
  a signature printed for one route is refused by another.
- **Sign only what the server chose.** What the visitor types is not signed and
  is validated as usual.
- A signature does not expire and is not tied to a visitor. Anyone who has seen
  the page can send it again, any number of times. It is not bot protection:
  pair it with a captcha where abuse matters.
- Changing the site's salts invalidates every signature in a cached page.

### `Fragment`

```php
public static function response( $html, $extra = [] ) // WP_REST_Response
public static function capture( $callback )           // string
```

For fragment endpoints: routes that return rendered HTML to the product's own
JavaScript. Give them their own path segment, `/render/`, so they are not taken
for resource endpoints.

`response()` returns a `WP_REST_Response` (status 200) whose body is
`{ "html": "..." }` merged with `$extra`. `html` always holds `$html`: an `html`
key in `$extra` is ignored. The HTML is sent as given, so escaping is the job of
the template that made it.

`capture()` runs a callback that echoes and returns what it printed. The
callback is called with no arguments. If it throws, the buffer is closed and the
exception carries on to the caller.

```php
use AyeCode\SuperDuper\Rest\Fragment;

public function render_login_form( \WP_REST_Request $request ) {
    $html = Fragment::capture( function () use ( $request ) {
        uwp_get_template( 'login.php', [ 'redirect_to' => $request['redirect_to'] ] );
    } );

    return Fragment::response( $html, [ 'title' => __( 'Log in', 'userswp' ) ] );
}
```

```js
UsersWP.api.get( 'render/login-form', { redirect_to: location.href } ).then( function ( body ) {
    aui_modal( body.title, body.html );
} ).catch( function () {
    window.location = link.href; // The link is real: follow it.
} );
```

A fragment endpoint has no page context: no global `$post`, no main query. It
takes what it needs as arguments. Scripts and styles the fragment enqueues are
not printed.

### `Fragment::assets()` and `AyeCode.load_assets()`

Markup rendered in a REST request can enqueue scripts and styles the page never loaded:
a payment form drawn in a modal needs its gateway's SDK. Send them with the HTML:

```php
return Fragment::response( $html, [ 'assets' => Fragment::assets() ] );
```

`Fragment::assets()` returns `{ scripts: [], styles: [] }`: everything enqueued so far with
its dependencies, in load order. Each script has `handle`, `src`, `before` (localised data
and inline code added before it), `after`, and `attrs` (attributes added on
`script_loader_tag`). Enqueue with the full source inside the render: handles registered on
`wp_enqueue_scripts` do not exist in a REST request.

On the page, load them before inserting the markup:

```js
api.get( 'render/payment-form', query ).then( function ( res ) {
	return AyeCode.load_assets( res.assets ).then( function () {
		target.innerHTML = res.html;
	} );
} );
```

A script or style the page already has (matched by the id WordPress prints,
`{handle}-js` or `{handle}-css`) is skipped, and each script loads once per page.

### `ClientAssets`

```php
const HANDLE = 'ayecode-api';
public static function register(): void  // Hooked by the package. Does nothing when the handle is already registered.
public static function settings(): array // [ 'root' => ..., 'nonce' => ..., 'nonceEndpoint' => ... ]
```

Products have no reason to call either. Depend on the handle.

---

## Tests

```bash
php tests/rest/run.php          # the PHP helpers and the script registration (boots WordPress)
node tests/rest/client-test.js  # the client, with a stubbed fetch (Node 18 or later)
```
