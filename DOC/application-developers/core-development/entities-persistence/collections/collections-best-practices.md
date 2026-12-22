# Best Practices for Collections

## Keep Collections During Processing

Keep `Collection` objects in callbacks, controllers, and other processing code. Iterate with `foreach` or use methods such as `count()` and `first()` directly on the collection. Use `toArray()` when the receiving code requires a PHP array.

## Declare call values explicitly

For `create()`, `update()`, and other business methods that accept named values, declare the complete PHP associative array at the call site. Include all the values the caller intends to pass. In a partial update, list only the fields the operation needs to change.

```php
Category::create([
    'name'        => $name,
    'description' => $description
]);
```

Building an argument array in several steps can hide required values, scatter field definitions across variables, and make duplicate-key behavior hard to see. That makes the call harder to review, debug, and change.

Use an array union with `+`, `array_merge()`, `array_filter()`, `array_flip()`, or a custom key transformation such as `array_flip_keys()` when the operation needs a real transformation, such as filtering source records by a business condition. For a fixed set of fields, keep the keys and values visible at the call site. Readability at the call site takes priority over reducing line count.

## Ensuring Data Consistency

### Challenges in Complex Entity Logic

When working with complex entities, ensuring data consistency can involve non-trivial logic. For example:
- Updating certain fields may require additional processing to maintain coherence.
- Changes to child objects may trigger updates to parent objects, and vice versa.
- The order of updates may be critical to avoid data conflicts.

### Strategy for Consistency

1. **Use named ORM actions**
   - Declare reusable synchronization logic in the entity's `getActions()`.
   - Invoke the action on the target collection with `->do('action_name')`.

2. **Controller Logic**:
   - Define controllers to handle front-end actions and restrict unauthorized operations.
   - Use `ObjectManager::disableEvents()` to avoid conflicts with other events.

3. **Sequence Updates**:
   - Apply updates in a specific order to ensure consistency.

---

## Notes on Performance

- **Lazy Loading**: Load only the fields you need to reduce memory usage.
- **Avoid Overly Complex Chains**: While chaining methods improves readability, overly complex chains can reduce maintainability.
- **Error Handling**: Use `try-catch` blocks to handle exceptions during bulk operations.

For more on controllers, see Controller Documentation.

---

