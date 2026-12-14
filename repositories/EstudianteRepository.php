<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Estudiante.php';

/**
 * Repositorio PDO para la entidad Estudiante (REQ-DOM-01 / CU-01).
 */
final class EstudianteRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
    }

    /**
     * Registra un nuevo estudiante validando que la matrícula (y CI) sean únicos.
     *
     * @throws DomainException si ya existe la matrícula o el CI.
     */
    public function registrar(Estudiante $e): Estudiante
    {
        if ($this->buscarPorMatricula($e->getMatricula()) !== null) {
            throw new DomainException(
                sprintf('Ya existe un estudiante registrado con la matrícula "%s".', $e->getMatricula())
            );
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO estudiantes (matricula, nombre_completo, ci, correo, telefono)
             VALUES (:matricula, :nombre_completo, :ci, :correo, :telefono)'
        );

        try {
            $stmt->execute([
                ':matricula'       => $e->getMatricula(),
                ':nombre_completo' => $e->getNombreCompleto(),
                ':ci'              => $e->getCi(),
                ':correo'          => $e->getCorreo(),
                ':telefono'        => $e->getTelefono(),
            ]);
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                $msg = str_contains($ex->getMessage(), 'uq_estudiantes_ci')
                    ? sprintf('Ya existe un estudiante registrado con el CI "%s".', $e->getCi())
                    : sprintf('Ya existe un estudiante registrado con la matrícula "%s".', $e->getMatricula());
                throw new DomainException($msg, 0, $ex);
            }
            throw $ex;
        }

        $e->asignarId((int) $this->pdo->lastInsertId());

        return $e;
    }

    /**
     * @return list<Estudiante>
     */
    public function listarTodos(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id_estudiante, matricula, nombre_completo, ci, correo, telefono
             FROM estudiantes
             ORDER BY nombre_completo ASC'
        );
        $stmt->execute();

        $lista = [];
        foreach ($stmt->fetchAll() as $fila) {
            $lista[] = $this->mapear($fila);
        }

        return $lista;
    }

    public function buscarPorMatricula(string $matricula): ?Estudiante
    {
        $matricula = strtoupper(trim($matricula));
        if ($matricula === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id_estudiante, matricula, nombre_completo, ci, correo, telefono
             FROM estudiantes
             WHERE matricula = :matricula
             LIMIT 1'
        );
        $stmt->execute([':matricula' => $matricula]);
        $fila = $stmt->fetch();

        return $fila !== false ? $this->mapear($fila) : null;
    }

    /**
     * @param array<string, mixed> $fila
     */
    private function mapear(array $fila): Estudiante
    {
        return new Estudiante(
            (int) $fila['id_estudiante'],
            (string) $fila['matricula'],
            (string) $fila['nombre_completo'],
            (string) $fila['ci'],
            (string) $fila['correo'],
            (string) $fila['telefono']
        );
    }
}
