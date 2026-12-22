<?php

namespace App\Services\Ai;

class ContentValidator
{
    /**
     * C.9: Parse skills and contacts from user prompt text.
     * Looks for patterns: "Bacarıqlar: skill1, skill2" and "Əlaqə: type1 | type2"
     */
    public static function parsePromptSource(string $prompt): array
    {
        $source = [
            'skills' => [],
            'contacts' => [],
        ];

        // Look for skills section: "Bacarıqlar: ..." or "Skills: ..."
        if (preg_match('/(Bacarıqlar|Skills?)[\s:]+([^\n]+)/i', $prompt, $m)) {
            $skillsText = $m[2];
            // Split by comma or pipe, trim and filter
            $skills = preg_split('/[,|]/', $skillsText);
            $skills = array_map('trim', $skills);
            $skills = array_filter($skills, fn($s) => !empty($s) && strlen($s) < 50);
            $source['skills'] = array_values($skills);
        }

        // Look for contacts section: "Əlaqə: ..." or "Contact: ..."
        if (preg_match('/(Əlaqə|Contact)[\s:]+([^\n]+)/i', $prompt, $m)) {
            $contactsText = $m[2];
            // Split by pipe or similar separators, trim and filter
            $contacts = preg_split('/[|,;]/', $contactsText);
            $contacts = array_map('trim', $contacts);
            $contacts = array_filter($contacts, fn($c) => !empty($c) && strlen($c) < 100);
            $source['contacts'] = array_values($contacts);
        }

        return $source; // Always return array structure, even if skills/contacts are empty
    }

    /**
     * Validate layout content against user input.
     * Returns array of warnings for missing/extra/changed items.
     */
    public static function validate(array $layout, array $userInput = []): array
    {
        $warnings = [];

        // Extract all text from layout
        $layoutTexts = self::extractTexts($layout);
        $layoutAssets = self::extractAssets($layout);

        // Check for required items
        if (isset($userInput['name']) && $userInput['name']) {
            if (!in_array($userInput['name'], $layoutTexts)) {
                $warnings[] = "MISSING_NAME: '{$userInput['name']}' not found in layout";
            }
        }

        if (isset($userInput['title']) && $userInput['title']) {
            if (!in_array($userInput['title'], $layoutTexts)) {
                $warnings[] = "MISSING_TITLE: '{$userInput['title']}' not found in layout";
            }
        }

        // Check skills (should be 1:1 match in chip elements)
        if (isset($userInput['skills']) && is_array($userInput['skills'])) {
            $layoutSkills = self::extractSkills($layout);
            foreach ($userInput['skills'] as $skill) {
                if (!in_array($skill, $layoutSkills)) {
                    $warnings[] = "MISSING_SKILL: '{$skill}' not found as chip element";
                }
            }
            // Check for extra skills not in input
            foreach ($layoutSkills as $skill) {
                if (!in_array($skill, $userInput['skills'])) {
                    $warnings[] = "EXTRA_SKILL: '{$skill}' in layout but not in user input";
                }
            }
        }

        // Check contacts (should be 1:1 match)
        if (isset($userInput['contacts']) && is_array($userInput['contacts'])) {
            $layoutContacts = self::extractContacts($layout);
            foreach ($userInput['contacts'] as $type => $value) {
                if ($value && !in_array($value, $layoutContacts)) {
                    $warnings[] = "MISSING_CONTACT_{$type}: '{$value}' not found";
                }
            }
            // Check for extra contacts
            foreach ($layoutContacts as $contact) {
                $found = false;
                foreach ($userInput['contacts'] as $value) {
                    if ($value === $contact) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $warnings[] = "EXTRA_CONTACT: '{$contact}' in layout but not in user input";
                }
            }
        }

        // Check image assets
        if (isset($userInput['asset_codes']) && is_array($userInput['asset_codes'])) {
            foreach ($userInput['asset_codes'] as $code) {
                if (!in_array($code, $layoutAssets)) {
                    $warnings[] = "MISSING_IMAGE: asset_code '{$code}' not used in layout";
                }
            }
        }

        return $warnings;
    }

    private static function extractTexts(array $layout): array
    {
        $texts = [];
        foreach ($layout['pages'] ?? [] as $page) {
            foreach ($page['elements'] ?? [] as $el) {
                if (($el['type'] ?? '') === 'text' && isset($el['text'])) {
                    $texts[] = $el['text'];
                }
            }
        }
        return $texts;
    }

    private static function extractAssets(array $layout): array
    {
        $assets = [];
        foreach ($layout['pages'] ?? [] as $page) {
            foreach ($page['elements'] ?? [] as $el) {
                if (in_array($el['type'] ?? '', ['img', 'image']) && isset($el['asset_code'])) {
                    $assets[] = $el['asset_code'];
                }
            }
        }
        return $assets;
    }

    private static function extractSkills(array $layout): array
    {
        $skills = [];
        foreach ($layout['pages'] ?? [] as $page) {
            foreach ($page['elements'] ?? [] as $el) {
                if (($el['type'] ?? '') === 'chip' && isset($el['text'])) {
                    $skills[] = $el['text'];
                }
            }
        }
        return $skills;
    }

    private static function extractContacts(array $layout): array
    {
        $contacts = [];
        foreach ($layout['pages'] ?? [] as $page) {
            foreach ($page['elements'] ?? [] as $el) {
                if (($el['type'] ?? '') === 'text' && isset($el['id']) && strpos($el['id'], 'contact') !== false) {
                    if (isset($el['text']) && $el['text']) {
                        $contacts[] = $el['text'];
                    }
                }
            }
        }
        return $contacts;
    }
}
