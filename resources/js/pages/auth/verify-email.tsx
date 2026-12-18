// Components
import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="E-poçt təsdiqi" />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    Qeydiyyat zamanı yazdığınız e-poçt ünvanına yeni təsdiq
                    linki göndərildi.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            Təsdiq məktubunu yenidən göndər
                        </Button>

                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm"
                        >
                            Çıxış
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'E-poçtunuzu təsdiqləyin',
    description:
        'E-poçtunuza göndərdiyimiz linkə klikləyərək ünvanınızı təsdiqləyin. Məktub görünmürsə, Spam qovluğunu yoxlayın.',
};
