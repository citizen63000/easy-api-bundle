<?php

namespace EasyApiBundle\Form\Model;

class FilterModel
{
    private ?array $defaultSort = [];

    private array $fields = [];

    private array $sortFields = [];

    private ?string $entityClass = null;

    private ?string $sort = null;

    private ?int $page = null;

    private ?int $limit = null;

    /** @var array<string, mixed> */
    private array $filterValues = [];

    /**
     * @param string[] $filters
     */
    public function __construct(array $filters = [])
    {
        foreach ($filters as $filter) {
            $this->__set($filter, null);
        }
    }

    public function __get(string $property): mixed
    {
        if (array_key_exists($property, $this->filterValues)) {
            return $this->filterValues[$property];
        }

        if (property_exists($this, $property)) {
            return $this->$property ?? null;
        }

        return null;
    }

    public function __set(string $property, mixed $value): void
    {
        if (property_exists($this, $property)) {
            $this->$property = $value;

            return;
        }

        $this->filterValues[$property] = $value;
    }

    /**
     * The model accepts any non-empty filter name, including filters with null values.
     */
    public function __isset(string $property): bool
    {
        return '' !== $property;
    }

    /**
     * @return array
     */
    public function getDefaultSort(): ?array
    {
        return $this->defaultSort;
    }

    /**
     * @param array|null $defaultSort
     */
    public function setDefaultSort(?array $defaultSort = null): void
    {
        $this->defaultSort = $defaultSort;
    }

    /**
     * @return array
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * @param array $fields
     */
    public function setFields(array $fields): void
    {
        $this->fields = $fields;
    }

    /**
     * @return array
     */
    public function getSortFields(): array
    {
        return $this->sortFields;
    }

    /**
     * @param array $sortFields
     */
    public function setSortFields(array $sortFields): void
    {
        $this->sortFields = $sortFields;
    }

    /**
     * @return string|null
     */
    public function getEntityClass(): ?string
    {
        return $this->entityClass;
    }

    /**
     * @param string $entityClass
     */
    public function setEntityClass(string $entityClass): void
    {
        $this->entityClass = $entityClass;
    }

    /**
     * @return string|null
     */
    public function getSort(): ?string
    {
        return $this->sort;
    }

    /**
     * @param string|null $sort
     */
    public function setSort(?string $sort): void
    {
        $this->sort = $sort;
    }

    /**
     * @return int
     */
    public function getPage(): ?int
    {
        return $this->page;
    }

    /**
     * @param int|null $page
     */
    public function setPage(?int $page = null): void
    {
        if (null !== $page) {
            $this->page = $page;
        }
    }

    /**
     * @return int
     */
    public function getLimit(): ?int
    {
        return $this->limit;
    }

    /**
     * @param int|null $limit
     */
    public function setLimit(?int $limit = null): void
    {
        if (null !== $limit) {
            $this->limit = $limit;
        }
    }

    /**
     * @return int
     */
    public function getFirstResult()
    {
        return ($this->getPage() - 1) * (int) $this->getLimit();
    }
}
