import { Zap } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useModelSelector, type ModelType } from '@/hooks/use-model-selector';

export function ModelSelector() {
    const { model, selectModel, allThemes } = useModelSelector();

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Select value={model} onValueChange={(v) => selectModel(v as ModelType)}>
                    <SelectTrigger className="w-auto border-0 bg-transparent px-2 py-1 h-9 focus:ring-0">
                        <div className="flex items-center gap-2">
                            <Zap className="h-4 w-4" />
                            <SelectValue />
                        </div>
                    </SelectTrigger>
                    <SelectContent align="end" className="w-56">
                        {Object.entries(allThemes).map(([key, theme]) => (
                            <SelectItem key={key} value={key}>
                                <div className="flex flex-col">
                                    <span className="font-medium">{theme.name}</span>
                                    <span className="text-xs text-muted-foreground">
                                        {theme.description}
                                    </span>
                                </div>
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </TooltipTrigger>
            <TooltipContent>
                <p>Select Claude model for the UI design</p>
            </TooltipContent>
        </Tooltip>
    );
}
