<?php

namespace EasyApiBundle\Entity\I18n;

class Text
{
    private ?int $id = null;

    private ?string $environment = null;

    private ?string $code = null;

    private ?string $value = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setEnvironment(string $environment): static
    {
        $this->environment = $environment;

        return $this;
    }

    public function getEnvironment(): ?string
    {
        return $this->environment;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    /**
     * Set value.
     *
     * @param string $value
     *
     * @return Text
     */
    public function setValue(string $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function getValue(): ?string
    {
        return $this->value;
    }

    public function getTranslationCode(): string
    {
        return strtolower($this->environment).$this->code;
    }
}
