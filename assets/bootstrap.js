import { startStimulusApp } from '@symfony/stimulus-bundle';

const app = startStimulusApp();
// Los controladores propios viven en assets/controllers y se registran solos.

export { app };
