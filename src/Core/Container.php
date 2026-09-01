<?php

// src/Core/Container.php

namespace App\Core;

/**
 * Container de Injeção de Dependência
 * Gerencia serviços, singletons e resolução de dependências
 */
class Container
{
    private static ?Container $instance = null;
    private array $bindings = [];
    private array $singletons = [];
    private array $instances = [];
    private array $aliases = [];
    private array $resolved = [];
    private array $contextual = [];
    
    /**
     * Construtor privado (Singleton)
     */
    private function __construct() {}
    
    /**
     * Obtém a instância do container (Singleton)
     */
    public static function getInstance(): Container
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Registra uma binding
     */
    public function bind(string $abstract, $concrete = null, bool $singleton = false): void
    {
        if ($concrete === null) {
            $concrete = $abstract;
        }
        
        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'singleton' => $singleton
        ];
        
        unset($this->instances[$abstract]);
        unset($this->resolved[$abstract]);
    }
    
    /**
     * Registra um singleton
     */
    public function singleton(string $abstract, $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
    }
    
    /**
     * Registra uma instância já existente
     */
    public function instance(string $abstract, $instance): void
    {
        $this->instances[$abstract] = $instance;
        $this->bindings[$abstract] = [
            'concrete' => $abstract,
            'singleton' => true
        ];
        $this->resolved[$abstract] = true;
    }
    
    /**
     * Registra um alias
     */
    public function alias(string $abstract, string $alias): void
    {
        $this->aliases[$alias] = $abstract;
    }
    
    /**
     * Registra uma binding contextual
     */
    public function when(string $concrete): ContextualBindingBuilder
    {
        return new ContextualBindingBuilder($this, $concrete);
    }
    
    /**
     * Resolve uma dependência
     */
    public function make(string $abstract, array $parameters = [])
    {
        // Verificar alias
        $abstract = $this->getAlias($abstract);
        
        // Verificar se já tem instância
        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }
        
        // Verificar se está resolvendo (evitar loop)
        if (in_array($abstract, $this->resolved)) {
            throw new \Exception("Dependência circular detectada para: {$abstract}");
        }
        
        // Marcar como resolvendo
        $this->resolved[] = $abstract;
        
        try {
            // Obter concrete
            $concrete = $this->getConcrete($abstract);
            
            // Resolver
            if ($concrete === $abstract || $concrete instanceof \Closure) {
                $object = $this->build($concrete, $parameters);
            } else {
                $object = $this->make($concrete, $parameters);
            }
            
            // Se for singleton, armazenar
            if ($this->isSingleton($abstract)) {
                $this->instances[$abstract] = $object;
            }
            
            // Remover da lista de resolução
            $this->resolved = array_diff($this->resolved, [$abstract]);
            
            return $object;
            
        } catch (\Exception $e) {
            // Remover da lista de resolução
            $this->resolved = array_diff($this->resolved, [$abstract]);
            throw $e;
        }
    }
    
    /**
     * Obtém o concrete de uma binding
     */
    private function getConcrete(string $abstract)
    {
        if (!isset($this->bindings[$abstract])) {
            return $abstract;
        }
        
        return $this->bindings[$abstract]['concrete'];
    }
    
    /**
     * Verifica se é singleton
     */
    private function isSingleton(string $abstract): bool
    {
        if (!isset($this->bindings[$abstract])) {
            return false;
        }
        
        return $this->bindings[$abstract]['singleton'];
    }
    
    /**
     * Obtém o alias real
     */
    private function getAlias(string $abstract): string
    {
        while (isset($this->aliases[$abstract])) {
            $abstract = $this->aliases[$abstract];
        }
        
        return $abstract;
    }
    
    /**
     * Constrói um objeto
     */
    private function build($concrete, array $parameters = [])
    {
        if ($concrete instanceof \Closure) {
            return $concrete($this, $parameters);
        }
        
        if (is_string($concrete) && class_exists($concrete)) {
            return $this->buildClass($concrete, $parameters);
        }
        
        throw new \Exception("Não foi possível construir: " . gettype($concrete));
    }
    
    /**
     * Constrói uma classe com reflexão
     */
    private function buildClass(string $class, array $parameters = [])
    {
        $reflection = new \ReflectionClass($class);
        
        if (!$reflection->isInstantiable()) {
            throw new \Exception("Classe não instanciável: {$class}");
        }
        
        $constructor = $reflection->getConstructor();
        
        if ($constructor === null) {
            return new $class();
        }
        
        $dependencies = $this->resolveDependencies(
            $constructor->getParameters(),
            $parameters
        );
        
        return $reflection->newInstanceArgs($dependencies);
    }
    
    /**
     * Resolve dependências
     */
    private function resolveDependencies(array $parameters, array $override = [])
    {
        $dependencies = [];
        
        foreach ($parameters as $parameter) {
            $name = $parameter->getName();
            
            // Verificar se foi passado como override
            if (isset($override[$name])) {
                $dependencies[] = $override[$name];
                continue;
            }
            
            // Verificar se tem tipo
            if ($parameter->getType() === null) {
                throw new \Exception("Não é possível resolver o parâmetro: {$name}");
            }
            
            $type = $parameter->getType();
            $className = $type->getName();
            
            if ($type->isBuiltin()) {
                throw new \Exception("Não é possível resolver o parâmetro built-in: {$name}");
            }
            
            if (!$type->allowsNull() && !class_exists($className) && !interface_exists($className)) {
                throw new \Exception("Classe não encontrada: {$className}");
            }
            
            try {
                $dependencies[] = $this->make($className);
            } catch (\Exception $e) {
                if (!$parameter->isOptional()) {
                    throw $e;
                }
                $dependencies[] = $parameter->getDefaultValue();
            }
        }
        
        return $dependencies;
    }
    
    /**
     * Verifica se uma binding existe
     */
    public function has(string $abstract): bool
    {
        $abstract = $this->getAlias($abstract);
        return isset($this->bindings[$abstract]) || isset($this->instances[$abstract]);
    }
    
    /**
     * Remove uma binding
     */
    public function remove(string $abstract): void
    {
        $abstract = $this->getAlias($abstract);
        unset($this->bindings[$abstract]);
        unset($this->instances[$abstract]);
        unset($this->resolved[$abstract]);
    }
    
    /**
     * Obtém todas as bindings
     */
    public function getBindings(): array
    {
        return $this->bindings;
    }
    
    /**
     * Obtém todas as instâncias
     */
    public function getInstances(): array
    {
        return $this->instances;
    }
    
    /**
     * Limpa o container
     */
    public function clear(): void
    {
        $this->bindings = [];
        $this->singletons = [];
        $this->instances = [];
        $this->aliases = [];
        $this->resolved = [];
        $this->contextual = [];
    }
}

/**
 * Builder para binding contextual
 */
class ContextualBindingBuilder
{
    private Container $container;
    private string $concrete;
    private array $needs = [];
    
    public function __construct(Container $container, string $concrete)
    {
        $this->container = $container;
        $this->concrete = $concrete;
    }
    
    public function needs(string $abstract): self
    {
        $this->needs[] = $abstract;
        return $this;
    }
    
    public function give($implementation): void
    {
        foreach ($this->needs as $need) {
            $this->container->bind($need, $implementation);
        }
    }
}