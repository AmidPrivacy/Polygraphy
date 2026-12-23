import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useModelSelector } from '@/hooks/use-model-selector';

export function ThemeShowcase() {
    const { model, theme } = useModelSelector();

    return (
        <div className="space-y-8 p-8">
            <div>
                <h2 className="text-2xl font-bold mb-2">Active Model: {theme.name}</h2>
                <p className="text-muted-foreground mb-6">{theme.description}</p>
            </div>

            <div className="grid gap-4 md:grid-cols-2">
                {/* Colors */}
                <Card className="p-6">
                    <h3 className="font-semibold mb-4">Colors</h3>
                    <div className="space-y-3">
                        {Object.entries(theme.colors).map(([key, value]) => (
                            <div key={key} className="flex items-center gap-3">
                                <div
                                    className="w-12 h-12 rounded"
                                    style={{ backgroundColor: value }}
                                />
                                <div className="flex-1">
                                    <p className="text-sm font-medium capitalize">{key}</p>
                                    <p className="text-xs text-muted-foreground">{value}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </Card>

                {/* Typography */}
                <Card className="p-6">
                    <h3 className="font-semibold mb-4">Typography</h3>
                    <div className="space-y-3">
                        {Object.entries(theme.typography).map(([key, value]) => (
                            <div key={key}>
                                <p className="text-sm font-medium capitalize">{key}</p>
                                <p className="text-xs text-muted-foreground">{value}</p>
                            </div>
                        ))}
                    </div>
                </Card>

                {/* Spacing */}
                <Card className="p-6">
                    <h3 className="font-semibold mb-4">Spacing</h3>
                    <div className="space-y-3">
                        {Object.entries(theme.spacing).map(([key, value]) => (
                            <div key={key}>
                                <p className="text-sm font-medium capitalize">{key}</p>
                                <p className="text-xs text-muted-foreground">{value}</p>
                            </div>
                        ))}
                    </div>
                </Card>

                {/* Other Properties */}
                <Card className="p-6">
                    <h3 className="font-semibold mb-4">Other Properties</h3>
                    <div className="space-y-3">
                        <div>
                            <p className="text-sm font-medium">Border Radius</p>
                            <p className="text-xs text-muted-foreground">{theme.borderRadius}</p>
                        </div>
                        <div>
                            <p className="text-sm font-medium">Shadows</p>
                            <p className="text-xs text-muted-foreground">{theme.shadows}</p>
                        </div>
                    </div>
                </Card>
            </div>

            {/* Component Examples */}
            <Card className="p-6">
                <h3 className="font-semibold mb-4">Component Examples</h3>
                <div className="flex flex-wrap gap-3">
                    <Button>Default Button</Button>
                    <Button variant="secondary">Secondary Button</Button>
                    <Button variant="outline">Outline Button</Button>
                    <Button variant="ghost">Ghost Button</Button>
                </div>
            </Card>
        </div>
    );
}
