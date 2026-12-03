<?php

namespace Task;

use config;
use \Mc\Sql\Crud;
use \Mc\Filesystem\Manager as FM;
use \Mc\Route;
use \Mc\Logger;
use \Core\Helper;
use ZipArchive;

class Manager
{
    public const dir = config::module_dir . "/task/";
    public const templates_dir = self::dir . "/templates/";

    private static function getTaskPath(string $taskId)
    {
        return FM::Normalize(config::tasks_dir . "/{$taskId}/");
    }

    private static function getTestTaskPath(string $taskId)
    {
        return FM::Normalize(self::getTaskPath($taskId) . "tests/");
    }

    public static function init()
    {
        // main menu
        if (\User\Manager::isLogged()) {
            config::addMainMenu([
                "Tasks" => "/?q=task/list",
            ]);
        }
    }

    public static function actions(): void
    {
        config::addAsideMenu([
            "list tasks" => "/?q=task/list",
            "add a task" => "/?q=task/create",
            "import task" => "/?q=task/import",
        ]);
    }

    /**
     * show form for task creation or, if POST data is present,
     * create new task.
     * @param array $params not used
     * @return string
     */
    #[Route("task/create")]
    public static function create(array $params): string
    {
        if (isset($_POST["create-task"])) {
            $taskId = self::insertData();
            self::createStructure($taskId);
            header("location:/?q=task/update/{$taskId}");
            return "";
        }
        self::actions();

        return Helper::Template("task.create", self::templates_dir)->Value();
    }

    #[Route("task/update")]
    public static function update(array $params): string
    {
        if (isset($_POST["update-task"])) {
            $taskId = filter_input(INPUT_POST, "task-id");
            self::updateData();
            header("location:/?q=task/update/{$taskId}");
            return "";
        }
        self::actions();
        $taskId = empty($params[0]) ? 0 : (int)$params[0];
        $task = self::get($taskId);
        $tpl = Helper::Template(
            "task.update",
            self::templates_dir
        );

        return $tpl->Fill([
            "task-id" => $task[\meta\tasks::ID],
            "task-name" => $task[\meta\tasks::NAME],
            "task-description" => $task[\meta\tasks::DESCRIPTION],
            "task-memory" => $task[\meta\tasks::MEMORY],
            "task-time" => $task[\meta\tasks::TIME],
            "task-tests" => self::getTaskTests($taskId),
        ])->Value();
    }

    /**
     * update task, return ID of updated task
     * @return string ID of updated task
     */
    private static function updateData(): string
    {
        $crud = new Crud(config::$db, \meta\tasks::__name__);
        $data = [
            \meta\tasks::ID => filter_input(INPUT_POST, "task-id"),
            \meta\tasks::NAME => filter_input(INPUT_POST, "task-name"),
            \meta\tasks::DESCRIPTION => filter_input(INPUT_POST, "task-description"),
            \meta\tasks::MEMORY => filter_input(INPUT_POST, "task-memory"),
            \meta\tasks::TIME => filter_input(INPUT_POST, "task-time"),
        ];
        Logger::StdErr()->Info("data prepared: " . json_encode($data));
        $crud->Update($data);
        return $data[\meta\tasks::ID];
    }

    /**
     * create new task.
     */
    private static function insertData()
    {
        $crud = new Crud(config::$db, \meta\tasks::__name__);
        $data = [
            \meta\tasks::NAME => filter_input(INPUT_POST, "task-name"),
            \meta\tasks::DESCRIPTION => filter_input(INPUT_POST, "task-description"),
            \meta\tasks::MEMORY => filter_input(INPUT_POST, "task-memory"),
            \meta\tasks::TIME => filter_input(INPUT_POST, "task-time"),
        ];
        Logger::StdErr()->info("data prepared: " . json_encode($data));
        return $crud->Insert($data);
    }

    /**
     * create new folder for task.
     */
    private static function createStructure(string $taskId)
    {
        mkdir(self::getTaskPath($taskId));
        mkdir(self::getTestTaskPath($taskId));
    }

    /**
     * Returns HTML, list of tasks, from <b>$param[0]</b> total <b>$param[1]</b> tasks.
     * If <b>$param[1]</b> not set, selects 20 tasks.
     * If <b>$param[0]</b> selects from first.
     *
     * @param array $params
     * @return string
     */
    #[Route("task/list")]
    public static function list(array $params): string
    {
        self::actions();
        $from = empty($params[0]) ? 0 : (int)$params[0];
        $offset = empty($params[1]) ? 20 : (int)$params[1];

        $crud = new Crud(config::$db, \meta\tasks::__name__);
        $tasks = $crud->All($from, $offset);

        $list = "";

        foreach ($tasks as $task) {
            $list .= Helper::Template(
                "tasklist.element",
                self::templates_dir
            )->Fill([
                "name" => $task[\meta\tasks::NAME],
                "memory" => $task[\meta\tasks::MEMORY],
                "time" => $task[\meta\tasks::TIME],
                "id" => $task[\meta\tasks::ID],
            ])->Value();
        }
        return Helper::Template(
            "tasklist",
            self::templates_dir
        )->Fill([
            "tasklist element" => $list
        ])->Value();
    }

    /**
     * remove task by ID then redirects to tasks list.
     * @param array $params - first element contains task ID
     */
    #[Route("task/remove")]
    public static function remove(array $params)
    {
        $id = empty($params[0]) ? -1 : (int)$params[0];


        config::$db->Delete(\meta\tasks::__name__, [\meta\tasks::ID => $id]);
        // delete tests
        config::$db->Delete(\meta\task_tests::__name__, [\meta\task_tests::TASK_ID => $id]);
        // delete files
        $taskPath = self::getTaskPath($id);
        FM::Unlink($taskPath);
        header("location:/?q=task/list");
        return "";
    }

    /**
     * view a task by ID.
     * @param array $params - first element contains task ID
     */
    #[Route("task/view")]
    public static function view(array $params)
    {
        self::actions();
        $taskId = empty($params[0]) ? -1 : (int)$params[0];
        $task = self::get($taskId);

        if (empty($task)) {
            return "";
        }

        return Helper::Template(
            "task.view",
            self::templates_dir
        )->Fill([
            "task-id" => $task[\meta\tasks::ID],
            "task-name" => $task[\meta\tasks::NAME],
            "task-description" => $task[\meta\tasks::DESCRIPTION],
            "task-time" => $task[\meta\tasks::TIME],
            "task-memory" => $task[\meta\tasks::MEMORY],
        ])->Value();
    }

    /**
     * Show form for test uploading
     * @param array $params
     */
    public static function tests(array $params)
    {
        $taskId = empty($params[0]) ? -1 : (int)$params[0];

        return Helper::Template(
            "task.tests.upload",
            self::templates_dir
        )->Fill([
            "task-id" => $taskId,
        ])->Value();
    }

    #[Route("task/export")]
    public static function export(array $params)
    {
        $taskId = empty($params[0]) ? -1 : (int)$params[0];

        $fileName = "task_{$taskId}.zip";
        $filePath = self::getTaskPath($taskId) . $fileName;
        $testsDir = FM::Implode([self::getTaskPath($taskId), "tests"]);

        // prepare task definition
        $task = config::$db->Select(\meta\tasks::__name__, ['*'],  [\meta\tasks::ID => $taskId])[0];
        // prepare tests definition
        $task_tests = config::$db->Select(\meta\task_tests::__name__, ['*'],  [\meta\task_tests::TASK_ID => $taskId]);

        $za = new ZipArchive;
        $za->open($filePath, ZipArchive::CREATE);
        $za->addFromString("task.json", json_encode($task));
        $za->addFromString("tests.json", json_encode($task_tests));

        // add tests
        $za->addEmptyDir("tests");
        foreach ($task_tests as $test) {
            $inputTestFile = FM::Implode([$testsDir, $test[\meta\task_tests::INPUT]]);
            $outputTestFile = FM::Implode([$testsDir, $test[\meta\task_tests::OUTPUT]]);
            $za->addFile($inputTestFile, "tests/" . $test[\meta\task_tests::INPUT]);
            $za->addFile($outputTestFile, "tests/" . $test[\meta\task_tests::OUTPUT]);
        }
        $za->close();

        header("Content-Type: application/zip");
        header("Content-Disposition: attachment; filename={$fileName}");
        header("Content-Length: " . filesize($filePath));

        readfile($filePath);
        exit();
    }

    #[Route("task/import")]
    public static function import(array $params)
    {
        if (isset($_POST["task-import"])) {
            self::importTask($_FILES['tests']['tmp_name']);
            header("location:/?q=task/list");
            exit();
        }
        self::actions();

        return Helper::Template(
            "task.import",
            self::templates_dir
        )->Value();
    }

    public static function importTask($zip)
    {
        if (file_exists($zip) === false) {
            Logger::StdErr()->Error("cant import task: file `{$zip}` does not exists");
            return -1;
        }
        $za = new ZipArchive;

        $za->open($zip, ZipArchive::RDONLY);
        // task definition
        $taskDefinition = $za->getFromName("task.json");
        $task = (array)json_decode($taskDefinition);
        unset($task[\meta\tasks::ID]);

        Logger::StdErr()->Info("data prepared: " . json_encode($task));
        $taskId = config::$db->Insert(\meta\tasks::__name__, $task);

        // tests definition
        self::createStructure($taskId);
        $outDir = self::getTestTaskPath($taskId);
        $testsDefinition = $za->getFromName("tests.json");
        $tests = (array)json_decode($testsDefinition);
        foreach ($tests as $test) {
            $test = (array)$test;
            unset($test[\meta\task_tests::ID]);
            $test[\meta\task_tests::TASK_ID] = $taskId;
            config::$db->Insert(\meta\task_tests::__name__, $test);
            file_put_contents($outDir . $test["input"], $za->getFromName("tests/" . $test["input"]));
            file_put_contents($outDir . $test["output"], $za->getFromName("tests/" . $test["output"]));
        }

        // extract tests
        self::createStructure($taskId);


        $za->close();
        return $taskId;
    }

    protected static function getTaskTests($taskId): string
    {
        $tests = config::$db->Select(
            \meta\task_tests::__name__,
            ["*"],
            [\meta\task_tests::TASK_ID => $taskId]
        );

        $result = "";
        foreach ($tests as $test) {
            $input = $test[\meta\task_tests::INPUT];
            $output = $test[\meta\task_tests::OUTPUT];
            $label = $test[\meta\task_tests::LABEL];
            $points = $test[\meta\task_tests::POINTS];
            $result .= "<tr><td>{$label}</td><td>{$input}</td><td>{$output}</td><td>{$points}</td></tr>\n";
        }
        return $result;
    }

    public static function get($taskId)
    {
        $crud = new Crud(config::$db, \meta\tasks::__name__);
        return $crud->Select($taskId);
    }

    #[Route("task/tests")]
    public static function testsUpload(array $params)
    {
        if (empty($params)) {
            return "task not found";
        }
        $taskId = (int)$params[0];

        if (empty($_FILES)) {
            return Helper::Template(
                "task.tests.upload",
                self::templates_dir
            )->Fill([
                "task-id" => $taskId,
            ])->Value();
        }
        return "";
    }

    #[Route("task/submit")]
    public static function submit(array $params)
    {
        $taskId = empty($params[0]) ? -1 : (int) $params[0];
        if ($taskId == -1) {
            header("location:/?q=task/list");
            return "";
        }

        self::actions();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return self::handleSubmit($taskId);
        }

        return Helper::Template(
            "task.submit",
            self::templates_dir
        )->Fill([
            "task-id" => $taskId,
            "task-name" => self::get($taskId)[\meta\tasks::NAME],
        ])->Value();
    }

    private static function handleSubmit(int $taskId): string
    {
        if (empty($_FILES['solution'])) {
            return "No file uploaded";
        }

        if (!\User\Manager::isLogged()) {
            header("location:/?q=user/login");
            return "";
        }

        $userId = (int) $_SESSION["user"][\meta\users::ID];

        $contestId = self::getContestIdByTask($taskId);
        if ($contestId === null) {
            return "Task is not part of any contest";
        }

        $file = $_FILES['solution'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return "Upload error: " . $file['error'];
        }

        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        if (!self::isValidExtension($extension)) {
            return "Invalid file extension: " . $extension;
        }

        $timestamp = time();
        $filename = $timestamp . "." . $extension;
        
        $uploadDir = config::contests_dir . "{$contestId}/{$taskId}/{$userId}/";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $filePath = $uploadDir . $filename;
        if (!move_uploaded_file($file['tmp_name'], $filePath)) {
            return "Failed to save file";
        }

        $contestTaskId = self::getContestTaskId($contestId, $taskId);
        
        $crud = new Crud(config::$db, \meta\solutions::__name__);
        $crud->Insert([
            \meta\solutions::CONTESTANT_ID => $userId,
            \meta\solutions::CONTEST_TASK_ID => $contestTaskId,
            \meta\solutions::TIMESTAMP => $timestamp,
            \meta\solutions::STATE => 0,
            \meta\solutions::POINTS => 0,
            \meta\solutions::PATH => $filePath,
        ]);

        header("location:/?q=contest/view/{$contestId}");
        return "";
    }

    private static function getContestIdByTask(int $taskId): ?int
    {
        $result = config::$db->Select(
            \meta\contest_tasks::__name__,
            [\meta\contest_tasks::CONTEST_ID],
            [\meta\contest_tasks::TASK_ID => $taskId]
        );
        if (empty($result)) {
            return null;
        }
        return (int) $result[0][\meta\contest_tasks::CONTEST_ID];
    }

    private static function getContestTaskId(int $contestId, int $taskId): ?int
    {
        $result = config::$db->Select(
            \meta\contest_tasks::__name__,
            ['id'],
            [
                \meta\contest_tasks::CONTEST_ID => $contestId,
                \meta\contest_tasks::TASK_ID => $taskId,
            ]
        );
        if (empty($result)) {
            return null;
        }
        return (int) $result[0]['id'];
    }

    private static function isValidExtension(string $extension): bool
    {
        $config = json_decode(file_get_contents(config::languages_config), true);
        foreach ($config as $profile) {
            if (isset($profile['extensions'])) {
                foreach ($profile['extensions'] as $ext) {
                    $ext = trim($ext);
                    if (strcasecmp($ext, $extension) === 0) {
                        return true;
                    }
                }
            }
        }
        return false;
    }
}
