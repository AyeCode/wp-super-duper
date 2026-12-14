# Abilities Bridge

One REST route, declared once in a product's map, becomes one WordPress ability.
That gives the same operation two more doors without writing it again:

| Door | Who uses it | How |
|---|---|---|
| REST | the product's own JavaScript, mobile apps, integrations | the route itself |
| MCP | AI agents | the [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin lists and runs abilities |
| WP-CLI | developers, test scripts, deploy scripts | `wp ability run`, built into WP-CLI 3 |

The bridge is three classes in `src/Abilities/`. None of them refers to a block
class. It lives in Super Duper because every AyeCode product already requires
the package, and because it depends on the REST helpers beside it.

| Part | What it does |
|---|---|
| `Abilities\Bridge` | Reads the maps, registers the abilities, checks permission, dispatches the route |
| `Abilities\Schema` | Turns a route's `args` into the JSON Schema an agent fills in |
| `Abilities\RouteAbility` | The ability class: reads its schema from the route the first time it is asked |

Requires WordPress 6.9 for the Abilities API. On an older WordPress the two
hooks the bridge listens on never fire and nothing happens.

---

## The rule

**The route is the authority.** An ability adds nothing of its own:

- its input schema is the route's `args` (plus `_fields` on a GET route: the
  standard REST field picker, which every route accepts but none declares; the
  bridge applies it to the result as a served request would),
- its permission is the route's `permission_callback`,
- running it dispatches the route with `rest_do_request()`, which validates and
  checks permission again.

So a product writes a service and a REST controller, and one map entry per
route. It writes no ability classes and no CLI commands.

---

## Adding a map

A product adds one map on the `ayecode_abilities_map` filter. The filter runs
only when the Abilities API builds its registry, so hook it with a callable
array and the class is not loaded on a normal request:

```php
add_filter( 'ayecode_abilities_map', [ \MyProduct\Api\Abilities::class, 'add_map' ] );
```

```php
namespace MyProduct\Api;

final class Abilities {

    public static function add_map( $maps ): array {
        $maps   = is_array( $maps ) ? $maps : [];
        $maps[] = [
            'category'  => [
                'slug'        => 'my-product',
                'label'       => __( 'My Product', 'my-product' ),
                'description' => __( 'Orders and customers of My Product.', 'my-product' ),
            ],
            'abilities' => [
                'my-product/orders-list' => [
                    'route'       => '/my-product/v1/orders',
                    'method'      => 'GET',
                    'effect'      => 'read',
                    'description' => __( 'List orders. Filter by status, customer or date.', 'my-product' ),
                ],
                'my-product/orders-refund' => [
                    'route'       => '/my-product/v1/orders/(?P<id>[\d]+)/refund',
                    'method'      => 'POST',
                    'effect'      => 'delete',
                    'idempotent'  => false,
                    'description' => __( 'Refund an order in full. The money is returned and this cannot be undone.', 'my-product' ),
                ],
            ],
        ];

        return $maps;
    }
}
```

The map is PHP, so it can loop. GeoDirectory builds one set of entries per post
type, because each has its own fields.

### Entry format

The key is the ability name: `product/ability`, lowercase letters, digits and
dashes, exactly one slash. Use the full product name (`geodirectory/...`, not
`geodir/...`) even where the REST namespace is abbreviated. An MCP client sees
the name with the slash as a dash: `geodirectory-places-create`.

| Key | Required | Value |
|---|---|---|
| `route` | yes | The route pattern exactly as passed to `register_rest_route()`, namespace included: `/geodir/v3/places/(?P<id>[\d]+)` |
| `method` | yes | The HTTP method of the handler to run |
| `effect` | yes | `read`, `write` or `delete`. See below |
| `description` | yes | One or two sentences an agent chooses the tool by. Say what it does, what to send and what cannot be undone |
| `label` | no | A short title. Defaults to the name: `places-create` gives "Places Create" |
| `idempotent` | no | Whether running it twice with the same input changes nothing more. Defaults to true for `read` and `delete`, false for `write` |
| `anonymous` | no | Allow a caller who is not logged in. Defaults to false. See [Who can run an ability](#who-can-run-an-ability) |

### Effect

| `effect` | Means | An agent client |
|---|---|---|
| `read` | Changes nothing. Must be a `GET` | may run it without asking |
| `write` | Creates or changes something that can be changed back | usually asks first |
| `delete` | Removes data or cannot be undone | warns before running |

`delete` is about consequence, not the HTTP method. Removing a favourite is a
`DELETE` request and a `write`. Running a maintenance tool is a `POST` and a
`delete`.

### What the bridge refuses

An entry that cannot be registered raises a developer notice and is skipped:

- no `route`, `method`, `description` or `effect`, or an `effect` not in the list,
- a `read` that is not a `GET`,
- **any route under `/render/`.** Those return HTML for a browser to insert.

Two more rules the bridge cannot check, so they are yours:

- **Login, register, forgot password and any other route that starts or changes a
  session is never an ability.** A session belongs to a browser.
- **A route written for anonymous visitors and guarded by a captcha stays out.**

### The map is the audit

Every route a product registers is either in its map or left out on purpose.
Say why in the class docblock, so the decision is in one file:

```php
 * A route that is absent was left out on purpose:
 *
 * - `/render/*` returns HTML for a browser.
 * - `/media/upload` takes a file upload, which an ability's JSON input cannot carry.
```

---

## Super Duper's own abilities

Super Duper follows the same rule for the routes it registers. Its map is
`src/Abilities/Map.php`, category `super-duper`:

| Ability | Route | Effect |
|---|---|---|
| `super-duper/blocks-list` | `GET /ayecode/v3/blocks` | read |
| `super-duper/blocks-get` | `GET /ayecode/v3/blocks/{slug}` | read |
| `super-duper/ai-catalog` | `GET /ayecode/v3/ai/catalog` | read |
| `super-duper/ai-schemas` | `GET /ayecode/v3/ai/schemas` | read |
| `super-duper/ai-vocabulary` | `GET /ayecode/v3/ai/vocabulary` | read |
| `super-duper/ai-convert` | `POST /ayecode/v3/ai/convert` | write |

`ai-convert` saves nothing. It is a `write` only because a `read` must be a `GET`.
The routes left out, and why, are in the class docblock. The `ayecode_sd_abilities`
filter removes an entry a site should not offer.

## What a route needs

An ability is only as good as the route's `args`.

1. **Every argument has a `type` and a `description`.** They are what the agent
   reads. `mixed` is not a type: list the types the value may have.
2. **Every parameter the handler reads is declared.** The ability's schema sets
   `additionalProperties` to false, so a field that is not in `args` is refused
   before the route runs. A handler that reads an undeclared `$request['thing']`
   cannot be given one by an agent.
3. **A handler accepts JSON types.** An agent sends `12.5` and `true`, not
   `"12.5"` and `"1"`. Code written for a form, where everything is a string,
   needs the values cast before it sees them.
4. **A handler does not read `$_POST` or `$_REQUEST`.** An internal dispatch has
   neither. Read the request object.
5. **A collection sets `X-WP-Total` and `X-WP-TotalPages`.** The bridge returns
   such a response as `{ items, total, total_pages }`, because an agent never
   sees headers.

The parameters in a route's path are part of the input and always required:
`/places/(?P<id>[\d]+)` gives the ability a required integer `id`.

---

## Who can run an ability

**A logged-in user, with that user's permissions.** Before anything else the
bridge refuses a caller who is not logged in. Then it asks the route's own
`permission_callback`, with a request built from the input, so "may this user
edit listing 42" gets the same answer it would over REST.

The route checks again when the ability runs. The bridge's answer is the early
one (an agent's tool list, `wp ability can-run`) and grants nothing.

A `WP_Error` from the permission callback counts as a refusal only when its
status is 401 or 403. A 404 for an item that does not exist is let through, so
running the ability reports "not found" and not "no permission".

### `anonymous`

An entry may set `'anonymous' => true` to drop the logged-in requirement. The
route's own permission callback still runs. **No AyeCode product uses it.** Two
things to know before one does:

- The MCP Adapter refuses a caller who is not logged in, so the flag changes
  nothing for agents unless the site owner reconfigures the adapter.
- A route whose permission is `Rest\Permissions::public_request` (the Origin
  check) then runs for anyone the adapter lets in. That check stops a
  cross-site browser request. It is not a login and not bot protection.

### Where an ability is offered

The bridge sets `meta.mcp.public` to true and `meta.show_in_rest` to false.

So an ability is listed to MCP clients and runs from WP-CLI, and is **not**
offered on core's own `/wp-json/wp-abilities/v1/` endpoints. The route is
already the HTTP door, and core's run endpoint has no login check of its own.

---

## A route with arguments built on demand

WordPress registers every route on every REST request, so a route with many
arguments (one per custom field, say) costs every request that never uses them.
A product may register such a route with its fixed arguments and add the rest
on the `rest_endpoints` filter when a request needs them.

The bridge reads a route's arguments outside a dispatch, so it says when it is
about to:

```php
do_action( 'ayecode_abilities_route', $route, $method ); // the pattern as registered, the method in upper case
```

Hook it and add the `rest_endpoints` filter there. GeoDirectory's
`PostsController` does this for its listing routes.

## Telling an internal dispatch from a browser request

```php
\AyeCode\SuperDuper\Abilities\Bridge::is_dispatching(); // bool
```

True only while an ability is running its route. The bridge keeps the flag
itself and never reads it from the request, so no header or field can set it.
`wp_is_serving_rest_request()` cannot answer this: it is true for a browser's
request and also for an agent arriving through the MCP Adapter's own endpoint.

Use it where a route does something only a browser can satisfy. A captcha is
the case that needed it:

```php
// An ability run by a logged-in user has no browser behind it, so no widget and no token.
$bridge = '\AyeCode\SuperDuper\Abilities\Bridge';

if ( is_user_logged_in() && class_exists( $bridge ) && $bridge::is_dispatching() ) {
    return true;
}
```

It says nothing about who is asking, so check the user as well. With an older
Super Duper the class does not exist and the captcha stays on.

---

## Running an ability

### WP-CLI

`wp ability` ships with WP-CLI 3. There is no AyeCode command to install.

```bash
wp ability list --user=admin --fields=name,description
wp ability get geodirectory/places-create --user=admin
wp ability run geodirectory/places-search --user=admin --input='{"search":"cafe","per_page":5}'
wp ability run geodirectory/places-get --user=admin --id=123
wp ability can-run geodirectory/settings-update --user=editor --input='{"group_id":"general","id":"default_status","value":"publish"}'
```

`--user` is required. WP-CLI has no current user otherwise, and every ability
refuses an anonymous caller.

### An AI agent

Install and activate the MCP Adapter plugin. Its default server offers three
tools (discover abilities, get ability info, execute ability) and an agent looks
up what it needs, so the number of abilities does not crowd the agent's tool list.

On the same machine, over STDIO, with no password:

```bash
wp mcp-adapter serve --user=admin --server=mcp-adapter-default-server
```

Remotely, over HTTP, with an application password:

```
POST /wp-json/mcp/mcp-adapter-default-server
```

A route's error reaches the agent as a tool result flagged as an error, with
the route's own message.

### PHP

```php
$result = wp_get_ability( 'geodirectory/places-get' )->execute( [ 'id' => 123 ] );
```

---

## What it costs

| Request | What runs |
|---|---|
| A front-end or admin page | Two `add_action()` calls. No bridge class is loaded |
| A REST request, no MCP Adapter | The same |
| A REST request, MCP Adapter active | The adapter builds the registry, so each map is read and each entry registered. 36 GeoDirectory abilities took 0.3 ms |
| `wp ability ...` | As above |

Registering an ability does not build the REST server. A route's arguments are
read the first time an ability's schema is asked for.

---

## Tests

```bash
php tests/abilities/run.php
```

Registers routes and a map of its own, so it needs no other AyeCode plugin, and
creates no users or content. A product tests its own map against its real
routes: see `tests/abilities.php` in GeoDirectory.
