<?php
// Cargar variables de entorno
function loadEnv($path) {
    if (!file_exists($path)) {
        return;
    }
    
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        
        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        
        if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
            putenv(sprintf('%s=%s', $name, $value));
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

// Cargar el archivo .env
loadEnv(__DIR__ . '/.env');

// --- Configuración de la base de datos ---
$db_config = [
    'host' => $_ENV['DB_HOST'] ?? 'localhost',
    'username' => $_ENV['DB_USERNAME'] ?? 'root',
    'password' => $_ENV['DB_PASSWORD'] ?? '',
    'database' => $_ENV['DB_DATABASE'] ?? 'test'
];

// --- Función para cargar datos ---
function cargar_datos($db_config) {
    try {
        $pdo = new PDO("mysql:host={$db_config['host']};dbname={$db_config['database']}", 
                      $db_config['username'], $db_config['password']);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $query = "SELECT * FROM tmp_vins";
        $stmt = $pdo->prepare($query);
        $stmt->execute();
        
        $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Normalizar datos
        foreach ($datos as &$fila) {
            $fila['VIN'] = strtoupper(trim($fila['VIN'] ?? ''));
            $fila['ESTADO_FINAL'] = trim($fila['ESTADO_FINAL'] ?? '');
            $fila['CIUDAD_FINAL'] = trim($fila['CIUDAD_FINAL'] ?? '');
            $fila['ESTADO_CORREGIDO'] = trim($fila['ESTADO_CORREGIDO'] ?? '');
            $fila['CIUDAD_CORREGIDA'] = trim($fila['CIUDAD_CORREGIDA'] ?? '');
        }
        
        return $datos;
        
    } catch (PDOException $e) {
        die("Error de conexión: " . $e->getMessage());
    }
}

// --- Obtener filtros de la URL ---
$filtros = [
    'estados_finales' => $_GET['estados_finales'] ?? [],
    'ciudades_finales' => $_GET['ciudades_finales'] ?? [],
    'estados_corregidos' => $_GET['estados_corregidos'] ?? [],
    'ciudades_corregidas' => $_GET['ciudades_corregidas'] ?? [],
    'vin_busqueda' => $_GET['vin_busqueda'] ?? ''
];

// --- Cargar datos ---
$datos = cargar_datos($db_config);

// --- Aplicar filtros ---
$datos_filtrados = $datos;

if (!empty($filtros['estados_finales'])) {
    $datos_filtrados = array_filter($datos_filtrados, function($fila) use ($filtros) {
        return in_array($fila['ESTADO_FINAL'], $filtros['estados_finales']);
    });
}

if (!empty($filtros['ciudades_finales'])) {
    $datos_filtrados = array_filter($datos_filtrados, function($fila) use ($filtros) {
        return in_array($fila['CIUDAD_FINAL'], $filtros['ciudades_finales']);
    });
}

if (!empty($filtros['estados_corregidos'])) {
    $datos_filtrados = array_filter($datos_filtrados, function($fila) use ($filtros) {
        return in_array($fila['ESTADO_CORREGIDO'], $filtros['estados_corregidos']);
    });
}

if (!empty($filtros['ciudades_corregidas'])) {
    $datos_filtrados = array_filter($datos_filtrados, function($fila) use ($filtros) {
        return in_array($fila['CIUDAD_CORREGIDA'], $filtros['ciudades_corregidas']);
    });
}

if (!empty($filtros['vin_busqueda'])) {
    $datos_filtrados = array_filter($datos_filtrados, function($fila) use ($filtros) {
        return stripos($fila['VIN'], $filtros['vin_busqueda']) !== false;
    });
}

// --- Obtener valores únicos para filtros ---
$estados_finales_unicos = array_unique(array_filter(array_column($datos, 'ESTADO_FINAL')));
$ciudades_finales_unicas = array_unique(array_filter(array_column($datos, 'CIUDAD_FINAL')));
$estados_corregidos_unicos = array_unique(array_filter(array_column($datos, 'ESTADO_CORREGIDO')));
$ciudades_corregidas_unicas = array_unique(array_filter(array_column($datos, 'CIUDAD_CORREGIDA')));

sort($estados_finales_unicos);
sort($ciudades_finales_unicas);
sort($estados_corregidos_unicos);
sort($ciudades_corregidas_unicas);

// --- Calcular métricas ---
$total_vins = count($datos);
$con_estado_corregido = count(array_filter($datos, function($fila) { return !empty($fila['ESTADO_CORREGIDO']); }));
$con_ciudad_corregida = count(array_filter($datos, function($fila) { return !empty($fila['CIUDAD_CORREGIDA']); }));
$totalmente_corregidos = count(array_filter($datos, function($fila) { 
    return !empty($fila['ESTADO_CORREGIDO']) && !empty($fila['CIUDAD_CORREGIDA']); 
}));

// --- Datos para gráficos ---
$estados_finales_count = [];
foreach ($datos as $fila) {
    $estado = $fila['ESTADO_FINAL'] ?: 'Sin estado';
    $estados_finales_count[$estado] = ($estados_finales_count[$estado] ?? 0) + 1;
}

$estados_corregidos_count = [];
foreach ($datos as $fila) {
    $estado = $fila['ESTADO_CORREGIDO'] ?: 'Sin corrección';
    $estados_corregidos_count[$estado] = ($estados_corregidos_count[$estado] ?? 0) + 1;
}

$ciudades_finales_count = [];
foreach ($datos as $fila) {
    $ciudad = $fila['CIUDAD_FINAL'] ?: 'Sin ciudad';
    $ciudades_finales_count[$ciudad] = ($ciudades_finales_count[$ciudad] ?? 0) + 1;
}

$ciudades_corregidas_count = [];
foreach ($datos as $fila) {
    $ciudad = $fila['CIUDAD_CORREGIDA'] ?: 'Sin corrección';
    $ciudades_corregidas_count[$ciudad] = ($ciudades_corregidas_count[$ciudad] ?? 0) + 1;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Control de VINs - Estados y Ciudades</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f8f9fa;
            color: #333;
        }
        
        .container {
            display: flex;
            min-height: 100vh;
        }
        
        .sidebar {
            width: 300px;
            background: white;
            padding: 20px;
            box-shadow: 2px 0 5px rgba(0,0,0,0.1);
            height: 100vh;
            overflow-y: auto;
        }
        
        .main-content {
            flex: 1;
            padding: 20px;
        }
        
        .title {
            font-size: 2.5rem;
            margin-bottom: 30px;
            color: #1f2937;
        }
        
        .filter-group {
            margin-bottom: 20px;
        }
        
        .filter-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #374151;
        }
        
        select, input {
            width: 100%;
            padding: 10px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 14px;
        }
        
        select[multiple] {
            height: 120px;
        }
        
        .btn {
            background: #3b82f6;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            margin-top: 10px;
        }
        
        .btn:hover {
            background: #2563eb;
        }
        
        .metrics {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .metric-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .metric-value {
            font-size: 2rem;
            font-weight: bold;
            color: #1f2937;
        }
        
        .metric-label {
            color: #6b7280;
            margin-top: 5px;
        }
        
        .section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .section-title {
            font-size: 1.5rem;
            margin-bottom: 20px;
            color: #1f2937;
        }
        
        .table-container {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        
        th {
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
        }
        
        tr:hover {
            background: #f9fafb;
        }
        
        .charts {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .chart-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        @media (max-width: 768px) {
            .container {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                height: auto;
            }
            
            .metrics {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .charts {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="sidebar">
            <h3 style="margin-bottom: 20px; color: #1f2937;">Filtros</h3>
            
            <form method="GET" id="filtrosForm">
                <div class="filter-group">
                    <label class="filter-label">Estado Final</label>
                    <select name="estados_finales[]" multiple>
                        <?php foreach ($estados_finales_unicos as $estado): ?>
                            <option value="<?= htmlspecialchars($estado) ?>" 
                                <?= in_array($estado, $filtros['estados_finales']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($estado) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label class="filter-label">Ciudad Final</label>
                    <select name="ciudades_finales[]" multiple>
                        <?php foreach ($ciudades_finales_unicas as $ciudad): ?>
                            <option value="<?= htmlspecialchars($ciudad) ?>" 
                                <?= in_array($ciudad, $filtros['ciudades_finales']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ciudad) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label class="filter-label">Estado Corregido</label>
                    <select name="estados_corregidos[]" multiple>
                        <?php foreach ($estados_corregidos_unicos as $estado): ?>
                            <option value="<?= htmlspecialchars($estado) ?>" 
                                <?= in_array($estado, $filtros['estados_corregidos']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($estado) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label class="filter-label">Ciudad Corregida</label>
                    <select name="ciudades_corregidas[]" multiple>
                        <?php foreach ($ciudades_corregidas_unicas as $ciudad): ?>
                            <option value="<?= htmlspecialchars($ciudad) ?>" 
                                <?= in_array($ciudad, $filtros['ciudades_corregidas']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ciudad) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label class="filter-label">Buscar por VIN</label>
                    <input type="text" name="vin_busqueda" 
                           value="<?= htmlspecialchars($filtros['vin_busqueda']) ?>" 
                           placeholder="Ingrese VIN">
                </div>
                
                <button type="submit" class="btn">Aplicar Filtros</button>
                <button type="button" class="btn" onclick="limpiarFiltros()" 
                        style="background: #6b7280; margin-left: 10px;">Limpiar</button>
            </form>
        </div>
        
        <div class="main-content">
            <h1 class="title">🏢 Panel de Control de VINs - Estados y Ciudades</h1>
            
            <!-- Métricas -->
            <div class="metrics">
                <div class="metric-card">
                    <div class="metric-value"><?= $total_vins ?></div>
                    <div class="metric-label">Total VINs</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value"><?= $con_estado_corregido ?></div>
                    <div class="metric-label">Con Estado Corregido</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value"><?= $con_ciudad_corregida ?></div>
                    <div class="metric-label">Con Ciudad Corregida</div>
                </div>
                <div class="metric-card">
                    <div class="metric-value"><?= $totalmente_corregidos ?></div>
                    <div class="metric-label">Totalmente Corregidos</div>
                </div>
            </div>
            
            <!-- Tabla -->
            <div class="section">
                <h2 class="section-title">📋 Tabla de VINs</h2>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>VIN</th>
                                <th>Estado Final</th>
                                <th>Ciudad Final</th>
                                <th>Estado Corregido</th>
                                <th>Ciudad Corregida</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($datos_filtrados as $fila): ?>
                                <tr>
                                    <td><?= htmlspecialchars($fila['VIN']) ?></td>
                                    <td><?= htmlspecialchars($fila['ESTADO_FINAL']) ?></td>
                                    <td><?= htmlspecialchars($fila['CIUDAD_FINAL']) ?></td>
                                    <td><?= htmlspecialchars($fila['ESTADO_CORREGIDO']) ?></td>
                                    <td><?= htmlspecialchars($fila['CIUDAD_CORREGIDA']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p style="margin-top: 10px; color: #6b7280;">
                    Mostrando <?= count($datos_filtrados) ?> de <?= $total_vins ?> VINs
                </p>
            </div>
            
            <!-- Gráficos -->
            <div class="section">
                <h2 class="section-title">📈 Distribución por Estados</h2>
                <div class="charts">
                    <div class="chart-container">
                        <h3 style="margin-bottom: 15px;">Estados Finales</h3>
                        <canvas id="graficoEstadosFinales"></canvas>
                    </div>
                    <div class="chart-container">
                        <h3 style="margin-bottom: 15px;">Estados Corregidos</h3>
                        <canvas id="graficoEstadosCorregidos"></canvas>
                    </div>
                </div>
            </div>
            
            <div class="section">
                <h2 class="section-title">🏙️ Distribución por Ciudades</h2>
                <div class="charts">
                    <div class="chart-container">
                        <h3 style="margin-bottom: 15px;">Ciudades Finales</h3>
                        <canvas id="graficoCiudadesFinales"></canvas>
                    </div>
                    <div class="chart-container">
                        <h3 style="margin-bottom: 15px;">Ciudades Corregidas</h3>
                        <canvas id="graficoCiudadesCorregidas"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Datos para gráficos
        const estadosFinalesData = <?= json_encode($estados_finales_count) ?>;
        const estadosCorregidosData = <?= json_encode($estados_corregidos_count) ?>;
        const ciudadesFinalesData = <?= json_encode($ciudades_finales_count) ?>;
        const ciudadesCorregidasData = <?= json_encode($ciudades_corregidas_count) ?>;
        
        // Configuración de colores
        const colores = [
            '#3b82f6', '#ef4444', '#10b981', '#f59e0b', '#8b5cf6',
            '#ec4899', '#14b8a6', '#f97316', '#6366f1', '#84cc16',
            '#f87171', '#60a5fa', '#34d399', '#fbbf24', '#a78bfa'
        ];
        
        // Configuración común para gráficos
        const configComun = {
            type: 'bar',
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        };
        
        // Gráfico de Estados Finales
        new Chart(document.getElementById('graficoEstadosFinales'), {
            ...configComun,
            data: {
                labels: Object.keys(estadosFinalesData),
                datasets: [{
                    data: Object.values(estadosFinalesData),
                    backgroundColor: colores.slice(0, Object.keys(estadosFinalesData).length),
                    borderWidth: 0
                }]
            }
        });
        
        // Gráfico de Estados Corregidos
        new Chart(document.getElementById('graficoEstadosCorregidos'), {
            ...configComun,
            data: {
                labels: Object.keys(estadosCorregidosData),
                datasets: [{
                    data: Object.values(estadosCorregidosData),
                    backgroundColor: colores.slice(0, Object.keys(estadosCorregidosData).length),
                    borderWidth: 0
                }]
            }
        });
        
        // Gráfico de Ciudades Finales
        new Chart(document.getElementById('graficoCiudadesFinales'), {
            ...configComun,
            data: {
                labels: Object.keys(ciudadesFinalesData),
                datasets: [{
                    data: Object.values(ciudadesFinalesData),
                    backgroundColor: colores.slice(0, Object.keys(ciudadesFinalesData).length),
                    borderWidth: 0
                }]
            }
        });
        
        // Gráfico de Ciudades Corregidas
        new Chart(document.getElementById('graficoCiudadesCorregidas'), {
            ...configComun,
            data: {
                labels: Object.keys(ciudadesCorregidasData),
                datasets: [{
                    data: Object.values(ciudadesCorregidasData),
                    backgroundColor: colores.slice(0, Object.keys(ciudadesCorregidasData).length),
                    borderWidth: 0
                }]
            }
        });
        
        // Función para limpiar filtros
        function limpiarFiltros() {
            window.location.href = window.location.pathname;
        }
        
        // Auto-submit en cambios de filtro
        document.querySelectorAll('select, input').forEach(element => {
            element.addEventListener('change', function() {
                if (this.name !== 'vin_busqueda') {
                    document.getElementById('filtrosForm').submit();
                }
            });
        });
        
        // Submit con Enter en campo VIN
        document.querySelector('input[name="vin_busqueda"]').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                document.getElementById('filtrosForm').submit();
            }
        });
    </script>
</body>
</html>