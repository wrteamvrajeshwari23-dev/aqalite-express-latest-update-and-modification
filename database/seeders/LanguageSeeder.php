<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class LanguageSeeder extends Seeder
{
   
    public function run()
    {
        $supportedLanguageId = 16;
        
        $displayName = 'English';
        
        $systemTypeFiles = [
            1 => 'customer.json',  // Customer App
            2 => 'partner.json',   // Seller and delivery boy App
            3 => 'web.json',       // Website
            4 => 'panel.json'      // Admin panel
        ];
        
        $created = false;
        
        foreach ($systemTypeFiles as $systemType => $fileName) {
            $filePath = public_path('sample-file/' . $fileName);
            
            if (!File::exists($filePath)) {
                $this->command->warn("Sample file not found: {$fileName}. Skipping system type {$systemType}.");
                continue;
            }
            
            $jsonContent = File::get($filePath);
            
            $jsonData = json_decode($jsonContent, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->command->error("Invalid JSON in file: {$fileName}. Error: " . json_last_error_msg());
                continue;
            }
            
            $jsonString = json_encode($jsonData);
            
            $existingLanguage = Language::where('supported_language_id', $supportedLanguageId)
                ->where('system_type', $systemType)
                ->first();
            
            // Runs on every "Update database". Three-way merge of the row, the new sample file and `seeded_json`
            // (the sample the seeder applied last time):
            //  - key missing in the row            -> added, so apps show real labels instead of raw keys;
            //  - row still equals the old sample   -> follows the new sample (nobody edited it);
            //  - row differs from the old sample   -> an admin / app developer edited it, so it is kept.
            // The first run after this was introduced has no `seeded_json`: only missing keys are added.
            if ($existingLanguage) {
                $current = json_decode((string) $existingLanguage->json_data, true);
                $current = is_array($current) ? $current : [];
                $baseline = json_decode((string) $existingLanguage->seeded_json, true);
                $baseline = is_array($baseline) ? $baseline : null;

                $merged = $current;
                $added = 0;
                $updated = 0;
                foreach ($jsonData as $key => $value) {
                    if (!array_key_exists($key, $merged)) {
                        $merged[$key] = $value;
                        $added++;
                    } elseif ($baseline !== null && array_key_exists($key, $baseline)
                        && $merged[$key] === $baseline[$key] && $merged[$key] !== $value) {
                        $merged[$key] = $value;
                        $updated++;
                    }
                }
                $existingLanguage->update([
                    'json_data' => ($added || $updated) ? json_encode($merged) : $existingLanguage->json_data,
                    'seeded_json' => $jsonString,
                ]);
                $this->command->info("English system type {$systemType}: {$added} key(s) added, {$updated} follow the new sample, edited values kept");
            } else {
                if (!$created) {
                    Language::where('is_default', 1)->update(['is_default' => 0]);
                    $created = true;
                }
                Language::create([
                    'supported_language_id' => $supportedLanguageId,
                    'system_type' => $systemType,
                    'json_data' => $jsonString,
                    'seeded_json' => $jsonString,
                    'display_name' => $displayName,
                    'is_default' => 1,
                    'status' => 1
                ]);
                
                $this->command->info("Created English language for system type {$systemType} ({$fileName})");
            }
        }
        
        $this->command->info("English language seeder completed successfully!");
    }
}

