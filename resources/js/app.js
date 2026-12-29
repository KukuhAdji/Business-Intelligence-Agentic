import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import { briseChart } from './brise-charts';
import {
    briseSpaceGallery,
    initBriseReveals,
    initBriseAmbientSilk,
    initBriseScrollChoreography,
} from './brise-landing';
import { briseBaristaStage } from './brise-barista-stage';

window.Alpine = Alpine;
window.Chart = Chart;
window.briseChart = briseChart;
window.briseSpaceGallery = briseSpaceGallery;
window.initBriseReveals = initBriseReveals;
window.briseBaristaStage = briseBaristaStage;

document.addEventListener('DOMContentLoaded', () => {
    initBriseReveals();
    initBriseAmbientSilk();
    initBriseScrollChoreography();
});

Alpine.start();
