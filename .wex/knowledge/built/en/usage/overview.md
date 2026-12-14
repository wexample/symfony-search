`wexample/symfony-search` answers one question — *what, here, is called this?* — across
things that have nothing in common: rows in a table, pages in a router, and whatever else a
host application decides to make findable.

## Installation

```bash
composer require wexample/symfony-search
```

Then register the bundle in `config/bundles.php`:

```php
Wexample\SymfonySearch\WexampleSymfonySearchBundle::class => ['all' => true],
```

## Making an entity findable

The class says it is findable; the properties say on what.

```php
#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
#[Searchable(contexts: [AppSearchContext::HEADER], route: 'app_invoice_show')]
class Invoice extends AbstractEntity
{
    #[ORM\Column]
    #[SearchText]
    protected string $label;

    #[ORM\Column]
    #[SearchReference(points: 30)]
    protected string $reference;

    #[ORM\Column]
    #[SearchAmount(points: 40)]
    protected float $priceTotal;
}
```

Each attribute says what the property *is*, and the kind is the whole point: it decides the
SQL — a title is searched with `LIKE`, an amount with `=` on its absolute value, an address
whole — and the points, through the matching method of src/Class/SearchScore.php.
A kind that does not fit the query's shape adds no clause and no points: an amount is not
asked `dupont`, a title is not asked `15428`. So `15428` finds the invoice of 15428 before
the log whose id happens to be 15428.

The kinds shipped, each with its default points: `SearchText`, `SearchReference`,
`SearchAmount`, `SearchEmail`, `SearchId`, under src/Attribute/.

Declared on the property, the field travels with a renaming, and a trait bringing a column
may bring the way it is searched with it — a trait of the application, or of a package
allowed to name this one.

`wexample/symfony-helpers` is not allowed to: the api requires it and this package requires
the api, so the dependency would close a circle, and the suite's dependency check refuses
the import outright. Its traits — `HasTitleTrait`, `HasNameTrait`, `HasBodyTrait` — hold the
columns most entities are searched on, so those are named on the class:

```php
#[Searchable(fields: ['name', 'body' => new SearchText(points: 5)])]
```

A name alone takes the kind its column implies: a `string` or a `text` is read, a `decimal`
or a `float` is a figure. Anything else has to say what it is — a date, a boolean, an enum
say nothing about how they would be searched, and the registry refuses to guess rather than
guess wrong. Naming the kind is also how the default points are changed, as `body` does
above.

### Taking a field back

An entity using a trait it did not write may refuse what the trait declared, either where
the reader of the entity will see it:

```php
#[SearchIgnore]
#[ORM\Column]
protected ?string $title = null;
```

or on the class, for the entity that would rather not redeclare the property:

```php
#[Searchable(except: ['title'])]
```

## When the points are not a list

Six of the legacy's seven scoring functions were a field list in disguise. The seventh
halved its points in the header and doubled them on one field, and that one names a class:

```php
#[Searchable(scoring: TransactionSearchScoring::class)]
```

`wex app::state/rectify` writes `src/Search/TransactionSearchScoring.php`, implementing
src/Interface/SearchScoringInterface.php. It is handed the same builder the
declared fields go through, so it reads like the attribute would:

```php
public function score(SearchQuery $query, AbstractEntity $entity, SearchScore $score): void
{
    $score
        ->text($entity->getDescription())
        ->amount($entity->getAmount(), points: 80)
        ->email($entity->getContact()?->getEmail())
        ->inContext(SearchContext::HEADER, factor: .5);
}
```

Each method keeps the guard its kind needs — `->amount()` says nothing to a word,
`->email()` nothing to a fragment — so the class never asks `is_numeric()` itself. The
attributes on the properties still say what the SQL looks in; the class says what it is
worth.
A scoring class is a service: it may take the security or anything else in its constructor.

## Asking

```php
$results = $searchService->search(
    new SearchQuery('dupont', AppSearchContext::HEADER, maxResults: 10)
);
```

Over HTTP, the results are the collection of one entity like any other:

```
GET /_api/search-result/list?search=dupont&context=header&length=10
```

`type` restricts the answer to one kind — `?type=invoice` for one entity, `?type=route` for
pages only — or to a few, separated by commas: `?type=project,scenario`.

## When the entity has to reason

`#[Searchable]` covers the entity whose answer is a field list. The one whose answer depends
on who is asking — the legacy restricted its user list to other members, or to the user
alone — adds `provider: true` and gets a class:

```php
#[Searchable(fields: ['username', 'email'], provider: true)]
class User extends AbstractEntity
```

`wex app::state/rectify` then writes `src/Search/UserSearchProvider.php`, extending
src/Class/Provider/AbstractEntitySearchProvider.php. Only `configureQuery()`
is left to fill:

```php
protected function configureQuery(QueryBuilder $builder, SearchQuery $query): void
{
    $builder->andWhere(EntitySearchRunner::ALIAS.'.active = true');
}
```

The attribute stays on the entity, and everything in it — fields, title, route, weight —
is still what the provider searches with. What `provider: true` changes is only who runs
the query: the generic provider steps aside, because both answering would show every record
twice.

## Who may find what

Three things decide whether a record can come back, and only two of them are access
control.

- `minimum_role` (configuration) — who may search at all.
- `role` on `#[Searchable]` — who may find this entity: a reader without it gets none of its
  records, in a list or as an id a field posted back. Checked where every entity search
  passes, so a provider of its own cannot forget it.
- `contexts` — **not** access control. A context says where a result is meant to be shown,
  and it is the client that names it: anyone allowed to search can ask
  `?context=form_field&type=user` by hand. An entity some readers must never find says so
  with `role`, or with a provider narrowing its query by who asks.

```php
// Accounts: only who may administer them finds them.
#[Searchable(fields: ['email' => new SearchEmail(), 'username' => new SearchText()], role: 'ROLE_ADMIN')]
```

What is typed is matched as written: a `%` or a `_` is looked for, not a wildcard.

## Searching something that is not an entity

Implement src/Interface/SearchProviderInterface.php — usually by extending
src/Class/Provider/AbstractSearchProvider.php, which reads the key off the
class name and handles `supports()`. Autoconfiguration does the registration: a provider
joins the search by existing.

```php
class CommandSearchProvider extends AbstractSearchProvider
{
    public function provide(SearchQuery $query): iterable
    {
        foreach ($this->application->all() as $name => $command) {
            $score = SearchScoreHelper::fieldsScore($query->terms, [$name, $command->getDescription()]);

            if ($score > 0) {
                yield $this->createResult($name, $name)->setScore($score);
            }
        }
    }
}
```

The same road is the one to take for an entity whose visibility depends on who is asking:
`#[Searchable]` covers the entities that do not reason, and a provider written by hand
covers the ones that do.

## The front

The bundle ships its own section — src/Controller/Pages/SearchController.php
and assets/pages/search/ — which reads the application it runs in rather than
describing itself: the providers come from the tag, the searchable entities from the
attributes they carry, the endpoint from the router. An application lists it with one line
in its layout:

```twig
{{ menu_item_collapsible_from_controller(render_pass, 'Wexample\\SymfonySearch\\Controller\\Pages') }}
```

A search box is dynamic through and through, so it is a Vue component —
assets/vue/search/search-box.vue — and so is the row it draws for each result,
assets/vue/search/search-result.vue. They live here rather than in
`wexample/symfony-design-system`, because they know this package's API: the box asks the
`searchResult` repository generated from src/Entity/SearchResult.php and sends
it `search`, `context` and `type`. What they borrow from the design system is its
vocabulary — the `bar` partial a row is drawn as — which is the part that knows nothing of
searching. The host application registers the repository on its API client:

```typescript
protected getRepositoryClasses() {
  return [...ownRepositories, ...searchRepositories];
}
```

Dropped anywhere in a template:

```twig
{{ vue(render_pass, '@WexampleSymfonySearchBundle/vue/search/search-box', { context: 'header', length: 8 }) }}
```

`type` keeps the box to some kinds of results, as the endpoint's `type` does — `type: 'market'`, `'project,scenario'`.

### One row per kind of result

The default row names a result's kind by what its provider says of it in the reader's language — `setData(['typeLabel' => …])` —, else by its raw type.

The box resolves the row from the result's `type`: a component registered as
`search-result-<type>` draws it, the default row draws everything else — pages included,
which is why nothing has to be declared for them. An application that wants its invoices
to look like invoices extends the box and registers the rows it adds, one Vue component
per entity, each with its `.vue.twig` required and its `.scss`:

```js
export default {
  extends: SearchBox,
  template: '#vue-template-app-vue-search-app-search-box',
  components: { SearchResultInvoice, SearchResultContact }
};
```

A row extends `search-result` and overrides what differs — an icon, the label of its type,
a block of the template. `wexample/symfony-design-system-demo` does exactly this for its
two entities, and the showcase's header uses that box rather than the bare one.

Arrows, Home, End and Enter walk the rows through the keyboard service of the loader, so
a dropdown and a modal open at once never both answer the same key. Escape closes it;
pressed again, it puts back the question the field was entered with — and only then, a box
with nothing of its own left to answer leaving Escape to whatever stands behind it, a modal
holding the field. A click outside is told by the overlay service, which is also why the
dropdown outlives the field losing focus: the click meant for a row is never lost on the
way to it. A result whose kind declared no `route` carries no url: its row stands as a
plain block rather than a link.

### Where the dropdown stands

It opens in the top layer, as a `popover`, placed by the design system's `floatingPlace`:
under the field, over it when the window ends first, and following it while the page moves.
So it is out of whatever clips or scrolls around the field — a modal's body, a collapsed
zone — and the box measures nothing of its own: the helper that places a tooltip, a step of
a tour and the design system's select places this too.

### Which pages are found

A page is a route served by a controller extending `AbstractPagesController` — the same
test the menu builder makes — reachable by GET without parameters, and open to the current
user by `#[IsGranted]`. Its title is the `page_title` its own translations declare, the one
the menu and the tab show; a route option `search_title` stands in when there is none, and
the route name humanised when there is neither. `options: ['searchable' => false]` hides a
page that has no business being found.

## In a form

src/Form/Type/EntitySearchInputType.php is a field whose value is a record
picked by searching for it. Bound to a relation, it reads which kind from the relation
itself:

```php
// Invoice::$client is a ManyToOne to Client, which carries #[Searchable].
->add('client', EntitySearchInputType::class)
```

Unmapped, or bound to something that is not a relation, it is told — by class or by the
type a query restricts itself to:

```php
->add('room', EntitySearchInputType::class, [
    'mapped' => false,
    EntitySearchInputType::OPTION_ENTITY_TYPE => 'demo_room',
    'placeholder' => true,
])
```

What the form posts is an identifier, in a hidden input like any other field; what it
hands back is the record. The person sees the search box narrowed to that one kind, then
the picked record — its title, subtitle and icon read from the record the field opens on,
the `selected_*` options standing in for a field handed a bare id. The rows do not link
there — picking is the point — and the context defaults to `form_field`, which is what lets
an entity be findable in a picker without appearing in the header.

A posted id is checked on the road the search took to offer it: the same context, the
narrowing of the entity's own provider, the role allowed to search. An id the person could
not have been offered fails the field like a malformed value, however real the record —
src/Service/EntityPicker.php is that check.

### Several records

```php
// Mail::$recipients is a ManyToMany to Contact.
->add('recipients', EntitySearchInputType::class, [
    EntitySearchInputType::OPTION_MULTIPLE => true,
    EntitySearchInputType::OPTION_MAX_VALUES => 5,
])
```

`multiple` posts one identifier per value, in `name[]` inputs as any multi-valued field
does, and hands back a collection — which Symfony writes through the relation's adder and
remover like any other. The relation has the last word on the option: a field holding
several bound to a `ManyToOne`, or holding one bound to a collection, is refused with a
message naming the option to add or to drop.

Each record is shown as a capsule carrying what takes it out, the box sitting under them.
The same record picked twice is still one record: the field ignores it, and
src/Form/DataTransformer/EntitySearchInputListTransformer.php collapses it
again on the way in, so a list posted by hand gains no duplicate either. At `max_values`
the box goes away rather than standing there refusing what it is handed, and comes back as
soon as a row leaves — and the count is made again on the server, where what the field drew
means nothing.

### A list without its box

`search` turned off leaves the records alone: no search field, only the rows and the way
out of each. For a relation something else fills — an uploader putting attachments on a
mail — where the field is how one is taken back off:

```php
->add('attachments', EntitySearchInputType::class, [
    EntitySearchInputType::OPTION_MULTIPLE => true,
    EntitySearchInputType::OPTION_SEARCH => false,
    EntitySearchInputType::OPTION_REMOVE_CONFIRM => true,
])
```

`remove_confirm` asks before a row goes, through the design system's confirm service;
`true` reads the question from the field's own translations, as a label does.

Nothing of this sends the form. A field whose every change is to be recorded at once is a
form saying so — `submit_on_change`, on the `AbstractForm` of `wexample/symfony-forms`,
which sends it as soon as any of its controls settles on a new value. What this field owes
that feature is a `change` event: its inputs are hidden and filled by hand, and nothing
raises `change` for what a program writes, so the field raises one itself once they hold
the new value. The dirty state of the loader's form listens to that same event.

The field lives here and not in `wexample/symfony-forms`, because it offers this package's
feature and would have nothing to show without it. src/Resources/config/ is
not where it is declared: assets/form/form_theme.html.twig holds its one
block and the extension prepends it to `twig.form_themes`, which Twig merges — so a bundle
brings the fields it offers rather than the form package carrying fields whose feature it
does not ship.

## Configuration

```yaml
# config/packages/wexample_symfony_search.yaml
wexample_symfony_search:
    # Who may search at all. ROLE_ANONYMOUS opens it to everyone.
    minimum_role: ROLE_USER
    # How many results a query asking for no number gets.
    max_results: 5
    # The most a query may ask for, whatever `length` it sends.
    max_results_limit: 50
    # The longest text searched; longer answers nothing.
    max_terms_length: 255
    # The entities a package declared findable that this application leaves
    # out: it has no page a result would lead to.
    excluded:
        - App\Entity\Draft
    # The page a result leads to, by class, for an entity its package declared
    # findable without one; it receives the entity id as `id`.
    routes:
        Wexample\SymfonyOrganization\Entity\Organization: organization_show
```

## Hiding a page from the search

A route is a page unless it says otherwise:

```php
#[Route(path: '/legal', name: 'app_legal', options: ['searchable' => false])]
```

And `['search_title' => 'Legal notice']` names it, for as long as nothing translates route
names.
