<?php

namespace App\Livewire;

use App\Models\Project;
use App\Models\TechStack;
use App\Models\DbSchema;
use App\Models\DbColumn;
use App\Models\ProjectCost;
use Livewire\Component;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use App\Services\AIService;
use App\Services\ProjectSpecPrompt;
use App\Services\WorkPlan;

class CreateProject extends Component
{
    // Form wizard states
    public int $step = 1;
    public string $description = '';
    public string $techOption = 'ai';
    
    // Manual tech selections
    public string $frontend = '';
    public string $backend = '';
    public string $database = '';
    public string $deployment = '';
    
    // Refinement questions
    public string $q1 = '';
    public array $q2 = [];
    public array $q3 = [];
    public array $q4 = [];
    public array $q5 = [];
    
    // Loading overlay
    public bool $generating = false;
    public int $genStep = 0;

    /**
     * Call Gemini API to generate the project specs and save to database.
     *
     * @return array|null
     */
    public function generateProjectBackend()
    {
        $user = auth()->user();
        $workspace = $user->currentWorkspace;

        if (!$workspace) {
            return ['error' => 'Silakan pilih atau buat workspace terlebih dahulu.'];
        }

        if ($workspace->tokens_balance < 10) {
            return ['error' => 'Saldo koin Anda tidak mencukupi untuk membuat proyek baru (Dibutuhkan 10 Token).'];
        }

        @set_time_limit(180);
        // API key loading and configurations are handled within AIService

        // 1. Prepare tech preference text
        $techPreference = "";
        if ($this->techOption === 'manual') {
            $techPreference = "The user has pre-selected these technologies:\n" .
                "- Frontend: " . ($this->frontend ?: 'AI choice') . "\n" .
                "- Backend: " . ($this->backend ?: 'AI choice') . "\n" .
                "- Database: " . ($this->database ?: 'AI choice') . "\n" .
                "- Deployment: " . ($this->deployment ?: 'AI choice') . "\n" .
                "Please respect these selections and build the tech stack, roadmap, and DB schema around them.";
        } else {
            $techPreference = "Suggest the most suitable tech stack for this project idea. Make it modern, popular, yet very beginner-friendly (e.g. React.js, Tailwind CSS, Laravel, MySQL, SQLite, Vercel, Railway).";
        }

        // 2. Prepare refinement questions details
        $refinementInfo = "Refinement details from user:\n" .
            "- Who this app helps and how they solve the problem today: " . ($this->q1 ?: 'Not specified') . "\n" .
            "- Scale: " . implode(', ', $this->q2) . "\n" .
            "- Budget constraints: " . implode(', ', $this->q3) . "\n" .
            "- Target users: " . implode(', ', $this->q4) . "\n" .
            "- Coding skill level: " . implode(', ', $this->q5);

        // 3. Prompt (standards, size limits and JSON shape live in ProjectSpecPrompt)
        $descTrimmed = trim($this->description);
        $prompt = ProjectSpecPrompt::forNewProject($descTrimmed, $techPreference, $refinementInfo);

        // 4. API Request
        try {
            $aiResult = AIService::call($prompt);
            if (isset($aiResult['error'])) {
                return ['error' => \App\Services\ProjectStudio::readableError($aiResult['error'])];
            }
            $data = $aiResult['data'];

            // Deduct tokens and log transaction
            $workspace->decrement('tokens_balance', 10);
            
            \App\Models\WorkspaceTransaction::create([
                'workspace_id' => $workspace->id,
                'user_id' => $user->id,
                'type' => 'generation',
                'amount' => -10,
                'description' => "Membuat Proyek Baru: {$data['title']} (-10 Token)",
            ]);

            // 5. Save to database under current user
            $slug = Str::slug($data['title']) . '-' . Str::random(4);
            
            $project = Project::create([
                'user_id' => auth()->id(),
                'workspace_id' => $workspace->id,
                'title' => $data['title'],
                'slug' => $slug,
                'description' => $data['description'],
                'prd_markdown' => $data['prd_markdown'],
                'first_deployment_cost' => $data['first_deployment_cost'] ?? 0,
                // Change ideas shown above the studio chat input
                'chat_suggestions' => \App\Services\ProjectStudio::cleanSuggestions($data['next_suggestions'] ?? null) ?: null,
            ]);

            // Save Tech Stacks
            if (!empty($data['tech_stacks'])) {
                foreach ($data['tech_stacks'] as $tech) {
                    TechStack::create([
                        'project_id' => $project->id,
                        'layer' => $tech['layer'] ?? '',
                        'name' => $tech['name'] ?? '',
                        'icon' => $tech['icon'] ?? '⚙️',
                        'description' => $tech['description'] ?? '',
                    ]);
                }
            }

            // Save the work plan (milestones, then their tasks)
            WorkPlan::save($project, $data);

            // Save Db Schemas & Columns
            if (!empty($data['db_schemas'])) {
                foreach ($data['db_schemas'] as $table) {
                    $schema = DbSchema::create([
                        'project_id' => $project->id,
                        'table_name' => $table['table_name'] ?? '',
                        'table_desc' => $table['table_desc'] ?? '',
                    ]);

                    if (!empty($table['columns'])) {
                        foreach ($table['columns'] as $col) {
                            DbColumn::create([
                                'db_schema_id' => $schema->id,
                                'name' => $col['name'] ?? '',
                                'type' => $col['type'] ?? '',
                                'nullable' => $col['nullable'] ?? 'Yes',
                                'desc' => $col['desc'] ?? '',
                            ]);
                        }
                    }
                }
            }

            // Save Project Costs
            if (!empty($data['costs'])) {
                foreach ($data['costs'] as $cost) {
                    ProjectCost::create([
                        'project_id' => $project->id,
                        'type' => $cost['type'] ?? 'one_time',
                        'name' => $cost['name'] ?? '',
                        'price' => $cost['price'] ?? 0,
                    ]);
                }
            }

            // Start the studio chat: the idea, a summary and the UI prototype offer
            \App\Services\ProjectStudio::seedConversation($project, $descTrimmed, $user->id);

            return [
                'success' => true,
                'slug' => $project->slug
            ];

        } catch (\Exception $e) {
            Log::error('Error generating project: ' . $e->getMessage());
            return ['error' => 'System exception: ' . $e->getMessage()];
        }
    }

    /**
     * Render the Livewire component.
     */
    public function render()
    {
        return view('livewire.create-project');
    }
}
