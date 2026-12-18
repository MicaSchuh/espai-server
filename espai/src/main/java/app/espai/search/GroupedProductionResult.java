package app.espai.search;

import app.espai.model.Production;
import app.espai.model.Venue;
import java.util.List;

/**
 *
 * @author rborowski
 */
public class GroupedProductionResult {
  
  private Production production;
  private List<Venue> venues;
  private List<String> cities;

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the production
   */
  public Production getProduction() {
    return production;
  }
  
  /**
   * @param production the production to set
   */
  public void setProduction(Production production) {
    this.production = production;
  }
  
  /**
   * @return the venues
   */
  public List<Venue> getVenues() {
    return venues;
  }
  
  /**
   * @param venues the venues to set
   */
  public void setVenues(List<Venue> venues) {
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
