package app.espai.sdk.model;

import java.util.List;

/**
 *
 * @author rborowski
 */
public class GroupedProductionResultDTO {
  
  private ProductionDTO production;
  private List<VenueDTO> venues;
  private List<String> cities;

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the production
   */
  public ProductionDTO getProduction() {
    return production;
  }
  
  /**
   * @param production the production to set
   */
  public void setProduction(ProductionDTO production) {
    this.production = production;
  }
  
  /**
   * @return the venues
   */
  public List<VenueDTO> getVenues() {
    return venues;
  }
  
  /**
   * @param venues the venues to set
   */
  public void setVenues(List<VenueDTO> venues) {
    this.venues = venues;
  }
  
  /**
   * @return the cities
   */
  public List<String> getCities() {
    return cities;
  }
  
  /**
   * @param cities the cities to set
   */
  public void setCities(List<String> cities) {
    this.cities = cities;
  }
  //</editor-fold>

}