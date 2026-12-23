import { useCallback, useEffect, useState } from 'react';

export type ModelType = 'haiku' | 'sonnet' | 'opus';

export interface ModelTheme {
  name: string;
  description: string;
  colors: {
    primary: string;
    secondary: string;
    accent: string;
    background: string;
    muted: string;
  };
  typography: {
    fontSize: string;
    fontWeight: string;
    letterSpacing: string;
  };
  spacing: {
    compact: string;
    normal: string;
    spacious: string;
  };
  borderRadius: string;
  shadows: string;
}

const MODEL_THEMES: Record<ModelType, ModelTheme> = {
  haiku: {
    name: 'Haiku',
    description: 'Minimal, fast & efficient',
    colors: {
      primary: 'hsl(240, 5.9%, 10%)',
      secondary: 'hsl(240, 4.8%, 95.9%)',
      accent: 'hsl(240, 5.9%, 90%)',
      background: 'hsl(0, 0%, 100%)',
      muted: 'hsl(240, 4.8%, 95.9%)',
    },
    typography: {
      fontSize: '0.875rem',
      fontWeight: '500',
      letterSpacing: '0.025em',
    },
    spacing: {
      compact: '0.5rem',
      normal: '1rem',
      spacious: '1.5rem',
    },
    borderRadius: '0.375rem',
    shadows: '0 1px 2px rgba(0, 0, 0, 0.05)',
  },
  sonnet: {
    name: 'Sonnet',
    description: 'Balanced & versatile',
    colors: {
      primary: 'hsl(221.2, 83.2%, 53.3%)',
      secondary: 'hsl(217.2, 32.6%, 17.5%)',
      accent: 'hsl(10, 78.8%, 54.3%)',
      background: 'hsl(0, 0%, 100%)',
      muted: 'hsl(210, 40%, 96%)',
    },
    typography: {
      fontSize: '1rem',
      fontWeight: '500',
      letterSpacing: '0',
    },
    spacing: {
      compact: '0.75rem',
      normal: '1.25rem',
      spacious: '2rem',
    },
    borderRadius: '0.5rem',
    shadows: '0 4px 6px rgba(0, 0, 0, 0.1)',
  },
  opus: {
    name: 'Opus',
    description: 'Premium & powerful',
    colors: {
      primary: 'hsl(262, 80%, 50%)',
      secondary: 'hsl(262, 80%, 30%)',
      accent: 'hsl(45, 93.4%, 47.5%)',
      background: 'hsl(0, 0%, 98%)',
      muted: 'hsl(220, 13%, 91%)',
    },
    typography: {
      fontSize: '1.125rem',
      fontWeight: '600',
      letterSpacing: '0.01em',
    },
    spacing: {
      compact: '1rem',
      normal: '1.5rem',
      spacious: '2.5rem',
    },
    borderRadius: '0.75rem',
    shadows: '0 20px 25px rgba(0, 0, 0, 0.15)',
  },
};

export function useModelSelector() {
  const [model, setModel] = useState<ModelType>('opus');
  const [mounted, setMounted] = useState(false);

  // Load from localStorage on mount
  useEffect(() => {
    const stored = localStorage.getItem('selected-model');
    if (stored && (stored === 'haiku' || stored === 'sonnet' || stored === 'opus')) {
      setModel(stored);
    }
    setMounted(true);
  }, []);

  // Save to localStorage when model changes
  const selectModel = useCallback((newModel: ModelType) => {
    setModel(newModel);
    if (typeof window !== 'undefined') {
      localStorage.setItem('selected-model', newModel);
    }
  }, []);

  const theme = MODEL_THEMES[model];

  return {
    model,
    selectModel,
    theme,
    allThemes: MODEL_THEMES,
    mounted,
  };
}
