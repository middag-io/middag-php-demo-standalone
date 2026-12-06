<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Persistence\Repository;

use LogicException;
use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Framework\Exception\MiddagNotFoundException;
use Middag\Framework\Persistence\Contract\EntityInterface;
use Middag\Framework\Persistence\Model;
use Middag\Framework\Persistence\ModelQuery;
use Middag\Framework\Persistence\Repository\AbstractRepository;

/**
 * The repository shape of the aggregates that keep Model semantics.
 *
 * Reads and writes run through the active-record model of the aggregate, so
 * its casts, global scopes, relations and cancelable `saving` listeners still
 * apply; the caller only ever sees entities built by the mapper from the model
 * attributes. The QueryBuilder seam of the parent stays available for the
 * queries that need no model.
 *
 * @template T of EntityInterface
 *
 * @extends AbstractRepository<T>
 */
abstract class ModelRepository extends AbstractRepository
{
    /**
     * @return null|T
     */
    public function find(int $id): ?EntityInterface
    {
        $model = $this->modelQuery()->find($id);

        return $model instanceof Model ? $this->toEntity($model) : null;
    }

    /**
     * The entity with this id; a missing one throws the not-found exception
     * the HTTP layer renders as 404.
     *
     * @return T
     */
    public function get(int $id): EntityInterface
    {
        return $this->find($id) ?? throw new MiddagNotFoundException(\sprintf('%s not found for the given key.', $this->newModel()::class));
    }

    /**
     * @return list<T>
     */
    public function findAll(): array
    {
        return $this->toEntities($this->modelQuery()->get());
    }

    public function countAll(): int
    {
        return $this->modelQuery()->count();
    }

    /**
     * Write the entity through its model and return its id, or null when a
     * cancelable `saving` listener of the model refused the write. A new
     * entity (no id) is inserted; an existing one is updated with its
     * fillable attributes only.
     *
     * A field the model cannot fill (neither fillable nor the primary key) is
     * refused when it carries a non-null value other than the stored one,
     * instead of being dropped while the id still comes back: such a column
     * has a dedicated write path on the repository. A null in the entity is
     * never a write: the entity may have been read before that path set the
     * column, and the stored value is kept.
     *
     * @param T $entity
     *
     * @throws LogicException when the entity changed a field the model cannot fill
     */
    public function store(EntityInterface $entity): ?int
    {
        $record = $this->mapper()->domainToDb($entity);
        $id = $entity->getId();
        $model = $id === null ? $this->newModel() : $this->newModel()->newQueryWithoutScopes()->find($id);
        if (!$model instanceof Model) {
            throw new MiddagNotFoundException(\sprintf('%s not found for the given key.', $this->newModel()::class));
        }

        $this->refuseUnfillableChanges($model, $record, $id === null);
        $model->fill($record);

        return $model->save() ? (int) $model->getKey() : null;
    }

    /**
     * The parent contract: like {@see store()}, but a refused write throws.
     *
     * @param T $entity
     */
    public function save(EntityInterface $entity): void
    {
        if ($this->store($entity) === null) {
            throw new LogicException(\sprintf('The saving guard of %s refused the write.', $this->newModel()::class));
        }
    }

    /**
     * @param T $entity
     */
    public function delete(EntityInterface $entity): void
    {
        $id = $entity->getId();
        $model = $id === null ? null : $this->newModel()->newQueryWithoutScopes()->find($id);

        if ($model instanceof Model) {
            $model->delete();
        }
    }

    /** A fresh, unsaved model of the aggregate. */
    abstract protected function newModel(): HelpdeskModel;

    /**
     * The model query with the global scopes of the model applied.
     *
     * @return ModelQuery<HelpdeskModel>
     */
    protected function modelQuery(): ModelQuery
    {
        return $this->newModel()->newQuery();
    }

    /**
     * @return T
     */
    protected function toEntity(Model $model): EntityInterface
    {
        return $this->mapper()->dbToDomain($this->attributes($model), []);
    }

    /**
     * Every attribute of the model with its cast applied; the hidden list of
     * the model does not apply here, a page picks its fields by name.
     *
     * @return array<string, mixed>
     */
    protected function attributes(Model $model): array
    {
        $record = [];
        foreach (array_keys($model->getAttributes()) as $key) {
            $record[$key] = $model->getAttribute($key);
        }

        return $record;
    }

    /**
     * @param iterable<Model> $models
     *
     * @return list<T>
     */
    protected function toEntities(iterable $models): array
    {
        $entities = [];
        foreach ($models as $model) {
            $entities[] = $this->toEntity($model);
        }

        return $entities;
    }

    /**
     * Throw when $record carries a value the model would silently drop: a key
     * that is neither fillable nor the primary key, holding a non-null value
     * other than the stored one (null for a new row). A null is skipped: a
     * stale read must not undo, or fail on, a mark set since.
     *
     * @param array<string, mixed> $record
     */
    private function refuseUnfillableChanges(Model $model, array $record, bool $isNew): void
    {
        foreach ($record as $key => $value) {
            if ($key === $model->getKeyName() || $model->isFillable($key)) {
                continue;
            }

            $stored = $isNew ? null : $model->getAttribute($key);
            if ($value !== null && $value !== $stored) {
                throw new LogicException(\sprintf('%s cannot write "%s" through store(): the column is not fillable on the model.', $model::class, $key));
            }
        }
    }
}
